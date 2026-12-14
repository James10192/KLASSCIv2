<?php

declare(strict_types=1);

namespace App\Domain\AcademicPilotage\Services;

use App\Models\User;
use App\Services\LMD\LmdJuryDecisionPolicy;
use App\Services\LMD\LmdUeAcquisitionPolicy;
use App\Services\Reinscription\BtsHistoricalDecisionPolicy;
use InvalidArgumentException;
use LogicException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/** Double validation d'une version observée, distincte d'une preuve de calcul. */
final class AcademicReferenceApprovals
{
    private const TABLE = 'esbtp_academic_reference_approvals';

    /** Catalogue léger : aucun JSON de maquette chargé avant sélection. */
    public function catalogue(int $anneeId, ?string $recherche, ?int $avant): array
    {
        $this->acteur();
        $lignes = DB::table('esbtp_academic_reference_versions as r')
            ->join('esbtp_classes as c', 'c.id', '=', 'r.classe_id')
            ->leftJoin(self::TABLE.' as a', function ($join): void {
                $join->on('a.reference_id', '=', 'r.id')
                    ->whereRaw('a.id = (SELECT MAX(h.id) FROM '.self::TABLE.' h WHERE h.reference_id = r.id)');
            })
            ->where('r.annee_universitaire_id', $anneeId)
            ->when($recherche !== null && $recherche !== '', fn ($q) => $q->where('c.name', 'like', '%'.$recherche.'%'))
            ->when($avant !== null, fn ($q) => $q->where('r.id', '<', $avant))
            ->orderByDesc('r.id')->limit(26)
            ->get(['r.id', 'r.classe_id', 'c.name as classe', 'r.periode', 'r.systeme', 'r.version',
                'r.capturee_le', 'a.status as statut', 'a.requested_by']);
        $page = $lignes->take(25)->values();

        return ['references' => $page, 'suivant' => $lignes->count() > 25 ? (int) $page->last()->id : null];
    }

    public function apercu(int $referenceId): array
    {
        $acteur = $this->acteur();
        $reference = $this->reference($referenceId, false);
        $empreinte = $this->empreinte($reference);
        $demandes = DB::table(self::TABLE.' as a')
            ->leftJoin('users as m', 'm.id', '=', 'a.requested_by')
            ->leftJoin('users as v', 'v.id', '=', 'a.decided_by')
            ->where('a.reference_id', $referenceId)->orderByDesc('a.id')->limit(20)
            ->get(['a.*', 'm.name as demandeur', 'v.name as validateur']);
        $derniere = $demandes->first();
        $distinct = $derniere && $derniere->status === 'pending' && (int) $derniere->requested_by !== (int) $acteur->id;
        $perimee = $derniere && ! hash_equals($derniere->empreinte, $empreinte);

        return [
            'reference' => $this->contenu($reference),
            'empreinte' => $empreinte, 'demandes' => $demandes,
            'perimee' => (bool) $perimee,
            'actions' => [
                'demander' => ! $derniere || $derniere->status === 'rejected',
                'approuver' => (bool) ($distinct && ! $perimee),
                'refuser' => (bool) $distinct,
            ],
        ];
    }

    public function demander(int $referenceId, string $empreinte, string $motif): int
    {
        $motif = $this->motif($motif);

        return DB::transaction(function () use ($referenceId, $empreinte, $motif): int {
            $acteur = $this->acteur();
            $reference = $this->reference($referenceId, true);
            $this->verifierEmpreinte($reference, $empreinte);
            $derniere = DB::table(self::TABLE)->where('reference_id', $referenceId)->orderByDesc('id')->lockForUpdate()->first();
            abort_if($derniere && $derniere->status !== 'rejected', 409, 'Une demande existe déjà pour cette version.');
            return (int) DB::table(self::TABLE)->insertGetId([
                'reference_id' => $referenceId, 'empreinte' => $empreinte,
                'status' => 'pending', 'requested_by' => $acteur->id, 'motif' => $motif,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function trancher(int $referenceId, int $demandeId, string $empreinte, string $decision, string $motif): void
    {
        $motif = $this->motif($motif);
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => 'Décision invalide.']);
        }
        DB::transaction(function () use ($referenceId, $demandeId, $empreinte, $decision, $motif): void {
            $acteur = $this->acteur();
            $reference = $this->reference($referenceId, true);
            $demande = DB::table(self::TABLE)->where('reference_id', $referenceId)->where('id', $demandeId)->lockForUpdate()->first();
            abort_unless($demande, 404);
            abort_if((int) $demande->requested_by === (int) $acteur->id, 403, 'Le demandeur ne peut pas trancher sa propre demande.');
            abort_unless($demande->status === 'pending', 409, 'La décision est déjà définitive.');
            $this->verifierEmpreinte($reference, $empreinte);
            // Un refus peut clore une demande obsolète après relecture.
            // L'empreinte originale de la demande reste intacte.
            if ($decision === 'approved') {
                abort_unless(hash_equals($demande->empreinte, $empreinte), 409, 'La référence a changé depuis la demande.');
                $maker = User::query()->find($demande->requested_by);
                abort_unless($maker && $maker->is_active && $maker->hasRole('superAdmin'), 409, 'Le demandeur n’est plus habilité.');
            }
            DB::table(self::TABLE)->where('id', $demandeId)->update([
                'status' => $decision, 'decided_by' => $acteur->id, 'motif_decision' => $motif,
                'decided_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    /**
     * Point de lecture pour un futur consommateur officiel : jamais de choix
     * implicite de la dernière version, ni d'assimilation à une preuve d'usage.
     * Le consommateur qui écrit doit verrouiller dans sa propre transaction.
     */
    public function approuvee(int $referenceId, int $classeId, int $anneeId, string $periode, string $systeme): array
    {
        return $this->lireApprobation($referenceId, $classeId, $anneeId, $periode, $systeme, false);
    }

    /**
     * Contrat pour un futur calcul officiel : la transaction du consommateur
     * doit englober la lecture, le calcul et la persistance de sa preuve.
     * Aucun rattachement à un résultat existant ni choix de version implicite.
     * Le consommateur contrôle séparément ses permissions métier.
     */
    public function politiquePourCalcul(
        int $referenceId, int $approvalId, string $empreinte,
        int $classeId, int $anneeId, string $periode, string $usage
    ): array {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Une transaction du consommateur est obligatoire.');
        }

        $systeme = match ($usage) {
            'acquisition_lmd', 'jury_lmd' => AcademicSystemNormalizer::LMD,
            'decision_bts' => AcademicSystemNormalizer::BTS,
            default => throw new LogicException('Usage de référence non reconnu.'),
        };
        $periods = new AcademicPeriodNormalizer;
        try {
            $canonique = $periods->normalize($periode);
        } catch (InvalidArgumentException) {
            abort(409, 'Période incompatible avec le calcul demandé.');
        }
        abort_unless($canonique === $periode && $canonique !== 'annuel'
            && ($systeme !== AcademicSystemNormalizer::BTS || $periode === 'semestre2'),
            409, 'Période incompatible avec le calcul demandé.');

        $preuve = $this->lireApprobation($referenceId, $classeId, $anneeId, $periode, $systeme, true);
        abort_unless($preuve['approval_id'] === $approvalId && hash_equals($preuve['empreinte'], $empreinte),
            409, 'La validation attendue ne correspond plus à la référence.');

        // Construire la politique depuis CE contenu vérifié, pas depuis une
        // deuxième lecture SQL ou des réglages actuels.
        $regles = json_decode(json_encode($preuve['reference']['contenu']->regles_observees, JSON_THROW_ON_ERROR),
            true, 512, JSON_THROW_ON_ERROR);
        $politique = match ($usage) {
            'acquisition_lmd' => LmdUeAcquisitionPolicy::depuisReference($regles),
            'jury_lmd' => LmdJuryDecisionPolicy::depuisReference($regles),
            'decision_bts' => BtsHistoricalDecisionPolicy::depuisReference($regles),
        };

        return $preuve + ['politique' => $politique, 'usage' => $usage];
    }

    /**
     * Maquette BTS semestrielle exacte, distincte de la politique de conseil S2.
     * La transaction du consommateur doit rester ouverte jusqu'à son écriture.
     */
    public function maquetteBtsPourCalcul(
        int $referenceId, int $approvalId, string $empreinte,
        int $classeId, int $anneeId, string $periode
    ): array {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Une transaction du consommateur est obligatoire.');
        }
        abort_unless(in_array($periode, ['semestre1', 'semestre2'], true), 409, 'Semestre BTS canonique requis.');
        $preuve = $this->lireApprobation($referenceId, $classeId, $anneeId, $periode, AcademicSystemNormalizer::BTS, true);
        abort_unless($preuve['approval_id'] === $approvalId && hash_equals($preuve['empreinte'], $empreinte),
            409, 'La validation attendue ne correspond plus à la référence.');

        return $preuve;
    }

    private function lireApprobation(
        int $referenceId, int $classeId, int $anneeId, string $periode, string $systeme, bool $verrou
    ): array {
        $reference = $this->reference($referenceId, $verrou);
        abort_unless((int) $reference->classe_id === $classeId && (int) $reference->annee_universitaire_id === $anneeId
            && $reference->periode === $periode && $reference->systeme === $systeme, 409, 'Référence hors périmètre.');
        $demande = DB::table(self::TABLE)->where('reference_id', $referenceId)->orderByDesc('id')
            ->when($verrou, fn ($q) => $q->lockForUpdate())->first();
        abort_unless($demande && $demande->status === 'approved' && $demande->decided_at !== null
            && $demande->decided_by !== null && (int) $demande->requested_by !== (int) $demande->decided_by, 409, 'Référence non approuvée.');
        $contenu = $this->contenu($reference);
        abort_unless(hash_equals($this->empreinteContenu($contenu), $demande->empreinte),
            409, 'Empreinte périmée : relire la référence.');

        return ['reference' => $contenu, 'approval_id' => (int) $demande->id, 'empreinte' => $demande->empreinte];
    }

    private function acteur(): User
    {
        // Ne pas utiliser isSuperAdmin() : ce helper vérifie une permission
        // générique. Ne jamais faire confiance à un ID acteur fourni au client.
        $id = auth()->id();
        $acteur = $id ? User::query()->find($id) : null;
        abort_unless($acteur && $acteur->is_active && $acteur->hasRole('superAdmin'), 403);

        return $acteur;
    }

    private function motif(string $motif): string
    {
        $motif = trim($motif);
        if (mb_strlen($motif) < 10 || mb_strlen($motif) > 500) {
            throw ValidationException::withMessages(['motif' => 'Motif de 10 à 500 caractères requis.']);
        }

        return $motif;
    }

    private function reference(int $id, bool $verrou): object
    {
        $reference = DB::table('esbtp_academic_reference_versions')->where('id', $id)
            ->when($verrou, fn ($q) => $q->lockForUpdate())->first();
        abort_unless($reference, 404);

        return $reference;
    }

    private function contenu(object $reference): array
    {
        $contenu = json_decode($reference->contenu, false, 512, JSON_THROW_ON_ERROR);
        abort_unless($contenu instanceof stdClass && ($contenu->schema ?? null) === 1
            && is_array($contenu->subjects ?? null) && $contenu->subjects !== []
            && ($contenu->regles_observees ?? null) instanceof stdClass, 409, 'Contenu de référence invalide.');

        return [
            'id' => (int) $reference->id, 'classe_id' => (int) $reference->classe_id,
            'annee_universitaire_id' => (int) $reference->annee_universitaire_id,
            'periode' => $reference->periode, 'systeme' => $reference->systeme,
            'version' => (int) $reference->version, 'contenu' => $contenu,
        ];
    }

    private function empreinte(object $reference): string
    {
        return $this->empreinteContenu($this->contenu($reference));
    }

    private function empreinteContenu(array $contenu): string
    {
        return hash('sha256', 'academic-reference-approval-v1:'.json_encode(
            $this->canonicaliser((object) $contenu), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
    }

    private function canonicaliser(mixed $valeur): mixed
    {
        if ($valeur instanceof stdClass) {
            $cles = get_object_vars($valeur);
            ksort($cles, SORT_STRING);
            foreach ($cles as $cle => $item) {
                $cles[$cle] = $this->canonicaliser($item);
            }

            return (object) $cles;
        }
        if (is_array($valeur)) {
            return array_map(fn ($item) => $this->canonicaliser($item), $valeur);
        }

        return $valeur;
    }

    private function verifierEmpreinte(object $reference, string $empreinte): void
    {
        abort_unless(hash_equals($this->empreinte($reference), $empreinte), 409, 'Empreinte périmée : relire la référence.');
    }
}
