<?php

namespace App\Services;

use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Les deux points d'encaissement verrouillent l'inscription avant toute lecture.
 * La clé et le reçu sont écrits dans la même transaction. La clé reste réservée
 * même si le reçu est ensuite annulé ou supprimé.
 */
final class SoumissionVersement
{
    /**
     * Une clé sans reçu peut encore arriver au guichet : elle reste la seule
     * réutilisable, sans expiration. On ne lit le détail que pour l'affichage.
     *
     * @return array{0: ?string, 1: ?int}
     */
    private static function courante(int $inscriptionId): array
    {
        $portee = ['user_id' => auth()->id(), 'inscription_id' => $inscriptionId];
        $cle = DB::table('reservations_versements')->where($portee)->value('cle');

        // Continuité pour les reçus émis avant la réservation côté serveur.
        $query = DB::table('soumissions_versements')->where($portee);
        if ($cle) {
            $query->where('cle', $cle);
        } else {
            $query->orderByDesc('created_at')->orderByDesc('paiement_id');
        }
        $soumission = $query->first(['cle', 'paiement_id']);

        return [$cle ?? $soumission?->cle, $soumission?->paiement_id];
    }

    public static function etat(int $inscriptionId): array
    {
        [$cle, $paiementId] = self::courante($inscriptionId);

        return self::details($inscriptionId, $cle, $paiementId);
    }

    private static function details(int $inscriptionId, ?string $cle, ?int $paiementId): array
    {
        if (!$paiementId) {
            return ['success' => true, 'state' => $cle ? 'reserved' : 'empty', 'submission_token' => $cle];
        }

        $paiement = ESBTPPaiement::where('inscription_id', $inscriptionId)->find($paiementId);
        if (!$paiement || !in_array($paiement->status, ['validé', 'en_attente'], true)) {
            return ['success' => true, 'state' => 'withdrawn', 'submission_token' => $cle];
        }

        return self::confirmation($paiement, true) + [
            'state' => 'recorded',
            'submission_token' => $cle,
            'montant' => $paiement->montant,
            'mode_paiement' => $paiement->libelleModeDocument(),
            'saisi_le' => $paiement->created_at?->format('d/m/Y à H:i'),
            'frais' => $paiement->libelle_categorie,
            'recu_url' => $paiement->status === 'validé' && auth()->user()->can('view', $paiement)
                ? route('esbtp.paiements.recu', $paiement) : null,
        ];
    }

    /**
     * Même verrou que les deux écritures comptables. Une nouvelle remise
     * doit confirmer la référence déjà vue, y compris entre deux postes.
     */
    public static function reserver(int $inscriptionId, ?string $precedente): array
    {
        return DB::transaction(function () use ($inscriptionId, $precedente) {
            ESBTPInscription::lockForUpdate()->findOrFail($inscriptionId, ['id']);
            [$courante, $paiementId] = self::courante($inscriptionId);
            if (($courante && !$paiementId) || $courante !== $precedente) {
                return self::details($inscriptionId, $courante, $paiementId);
            }

            $cle = (string) Str::uuid();
            DB::table('reservations_versements')->updateOrInsert(
                ['user_id' => auth()->id(), 'inscription_id' => $inscriptionId],
                ['cle' => $cle, 'created_at' => now()]
            );

            return ['success' => true, 'state' => 'created', 'submission_token' => $cle];
        });
    }

    public static function retrouver(?string $token, int $inscriptionId, array $donnees): ?ESBTPPaiement
    {
        $reservation = DB::table('reservations_versements')->where('user_id', auth()->id())
            ->where('inscription_id', $inscriptionId)->value('cle');
        if (!$token) {
            // Un ancien formulaire sans référence peut encore être ouvert sur un autre poste.
            if ($reservation) {
                self::conflit('Ce dossier a déjà une référence de caisse. Rechargez le formulaire pour retrouver le versement.');
            }

            return null;
        }

        $token = strtolower($token);
        $soumission = DB::table('soumissions_versements')->where('cle', $token)->first();
        if (!$soumission) {
            // Les anciens clients envoient leur propre UUID. L’accepter seulement
            // en l’absence de réservation pour ce dossier et cet agent. Une clé
            // réservée par un autre agent ou dossier ne lui appartient jamais.
            if ($reservation ? $reservation !== $token : DB::table('reservations_versements')->where('cle', $token)->exists()) {
                self::conflit();
            }

            return null;
        }

        if ((int) $soumission->inscription_id === $inscriptionId
            && (int) $soumission->user_id === auth()->id()
            && $soumission->empreinte === self::empreinte($donnees)) {
            return self::recu($inscriptionId, $soumission->paiement_id);
        }

        self::conflit();
    }

    public static function verifier(string $token, int $inscriptionId): ESBTPPaiement
    {
        $id = DB::table('soumissions_versements')->where('cle', strtolower($token))
            ->where('user_id', auth()->id())->where('inscription_id', $inscriptionId)->value('paiement_id');
        abort_unless($id, 404);

        return self::recu($inscriptionId, $id);
    }

    private static function recu(int $inscriptionId, int $id): ESBTPPaiement
    {
        $paiement = ESBTPPaiement::where('inscription_id', $inscriptionId)->find($id);
        if (!$paiement || !in_array($paiement->status, ['validé', 'en_attente'], true)) {
            self::conflit();
        }

        return $paiement;
    }

    private static function conflit(?string $message = null): never
    {
        $message ??= 'Cette saisie correspond déjà à une autre opération ou à un reçu retiré. Vérifiez le journal de caisse.';
        throw new HttpResponseException(request()->expectsJson()
            ? response()->json(['success' => false, 'message' => $message], 409)
            : redirect()->back()->with('error', $message));
    }

    private static function empreinte(array $donnees): string
    {
        ksort($donnees);

        return hash('sha256', json_encode($donnees, JSON_THROW_ON_ERROR));
    }

    public static function lier(?string $token, ESBTPPaiement $paiement, array $donnees): void
    {
        if ($token) {
            DB::table('soumissions_versements')->insert([
                'cle' => strtolower($token),
                'user_id' => auth()->id(),
                'inscription_id' => $paiement->inscription_id,
                'empreinte' => self::empreinte($donnees),
                'paiement_id' => $paiement->getKey(),
                'created_at' => now(),
            ]);
        }
    }

    public static function repriseInscription(ESBTPPaiement $existant, ESBTPInscription $inscription, bool $automatique): array
    {
        $confirmation = self::confirmation($existant, true) + [
            'duplicate' => true,
            'inscription_id' => $inscription->id,
            'confirmed' => false,
        ];
        if ($automatique && $inscription->workflow_step !== 'etudiant_cree') {
            $confirmation['message'] .= ' Inscription à vérifier.';
        }
        return $confirmation;
    }

    public static function confirmation(ESBTPPaiement $paiement, bool $replayed = false): array
    {
        return [
            'success' => true,
            'paiement_id' => $paiement->getKey(),
            'numero_recu' => $paiement->numero_recu,
            'paiement_status' => $paiement->status,
            'replayed' => $replayed,
            'message' => ($replayed ? 'Versement déjà enregistré. ' : 'Versement enregistré. ')
                .'Reçu '.$paiement->numero_recu.'. '
                .($paiement->status === 'validé' ? 'Paiement validé.' : 'En attente de validation.'),
        ];
    }
}
