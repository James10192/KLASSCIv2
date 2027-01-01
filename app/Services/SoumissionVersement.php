<?php

namespace App\Services;

use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

/**
 * Les deux points d'encaissement verrouillent l'inscription avant toute lecture.
 * La clé et le reçu sont écrits dans la même transaction. La clé reste réservée
 * même si le reçu est ensuite annulé ou supprimé.
 */
final class SoumissionVersement
{
    public static function retrouver(?string $token, int $inscriptionId, array $donnees): ?ESBTPPaiement
    {
        if (!$token) {
            return null;
        }

        $soumission = DB::table('soumissions_versements')->where('cle', strtolower($token))->first();
        if (!$soumission) {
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

    private static function conflit(): never
    {
        $message = 'Cette saisie correspond déjà à une autre opération ou à un reçu retiré. Vérifiez le journal de caisse.';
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
