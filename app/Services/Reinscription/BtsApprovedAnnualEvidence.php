<?php

declare(strict_types=1);

namespace App\Services\Reinscription;

use App\Domain\AcademicPilotage\Services\AcademicSystemNormalizer;
use App\Domain\BtsTroncCommun\BtsAnnualClassMapResolver;
use App\Domain\BtsTroncCommun\BtsPhaseResolver;
use App\Domain\BtsTroncCommun\ClasseOuvertureResolver;
use App\Models\ESBTPClasse;
use App\Models\ESBTPInscription;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Rapprochement des deux agrégats bruts d'un dossier BTS explicite.
 * Pas de décision, pas de preuve de fraîcheur des notes ou d'assiduité.
 * Le consommateur autorise le dossier et garde sa transaction ouverte.
 */
final class BtsApprovedAnnualEvidence
{
    public function __construct(
        private readonly BtsApprovedSemesterEvidence $semestres,
        private readonly ClasseOuvertureResolver $ouvertures,
        private readonly AcademicSystemNormalizer $systems,
    ) {}

    /** @param array{reference_id:int,approval_id:int,empreinte:string} $s1
     *  @param array{reference_id:int,approval_id:int,empreinte:string} $s2
     */
    public function lire(int $inscriptionId, int $anneeId, array $s1, array $s2): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Une transaction du consommateur est obligatoire.');
        }
        foreach ([$s1, $s2] as $reference) {
            abort_unless(is_int($reference['reference_id'] ?? null) && $reference['reference_id'] > 0
                && is_int($reference['approval_id'] ?? null) && $reference['approval_id'] > 0
                && is_string($reference['empreinte'] ?? null)
                && preg_match('/\A[a-f0-9]{64}\z/', $reference['empreinte']) === 1, 409, 'Référence explicite invalide.');
        }

        $inscription = ESBTPInscription::query()->whereKey($inscriptionId)
            ->where('annee_universitaire_id', $anneeId)->where('status', 'active')
            ->lockForUpdate()->first();
        abort_unless($inscription && $inscription->etudiant_id && $inscription->classe_id, 409, 'Inscription active hors périmètre.');
        $phases = $inscription->phases()->lockForUpdate()->get();
        $inscription->setRelation('phases', $phases);
        $inscription->load(['filiere', 'classe.filiere', 'phases.classe.filiere', 'phases.filiere',
            'inscriptionOrigine', 'inscriptionSpecialisation']);

        abort_unless($inscription->classe && $this->systems->normalize($inscription->classe->systeme_academique)
            === AcademicSystemNormalizer::BTS, 409, 'Inscription non BTS.');

        // Aucun vote des notes. Le legacy n'est accepté que si le lien
        // origine -> spécialisation est explicite, unique et cohérent.
        $origine = null;
        if ($phases->isEmpty()) {
            if ($inscription->isSpecialisation()) {
                $origine = $this->origineLegacy($inscription, $anneeId);
            } else {
                abort_if($inscription->inscription_origine_id || $inscription->inscriptionSpecialisation
                    || $inscription->filiere?->parent_id || $inscription->classe->filiere?->parent_id,
                    409, 'Parcours BTS sans phases explicites : vérification nécessaire.');
            }
        } else {
            abort_if($inscription->inscription_origine_id || $inscription->inscriptionSpecialisation,
                409, 'Parcours BTS mixte : vérification nécessaire.');
            foreach ([1, 2] as $numero) {
                $candidates = $phases->filter(fn ($phase) => $numero >= (int) $phase->semestre_debut
                    && $numero <= (int) ($phase->semestre_fin ?? $phase->semestre_debut));
                abort_unless($candidates->count() === 1, 409, 'Parcours BTS incomplet ou ambigu.');
            }
        }

        // Instances fraîches : ne jamais réutiliser la carte ou le parcours
        // mémorisés par une autre lecture du dossier dans la même requête.
        $cartes = new BtsAnnualClassMapResolver(new BtsPhaseResolver, $this->ouvertures);
        $carte = $cartes->resolveForInscription($inscription, $anneeId);
        $classe1 = (int) $carte['semestre1_classe_id'];
        $classe2 = (int) $carte['semestre2_classe_id'];
        if ($origine !== null) {
            abort_unless($carte['source_model'] === 'legacy_dual_inscription'
                && $classe1 === (int) $origine->classe_id && $classe2 === (int) $inscription->classe_id,
                409, 'Carte legacy incompatible avec les inscriptions liées.');
        }
        $ids = array_unique([$classe1, $classe2, (int) $inscription->classe_id]);
        $classes = ESBTPClasse::query()->whereIn('id', $ids)
            ->where('annee_universitaire_id', $anneeId)->get(['id', 'systeme_academique']);
        abort_unless($classes->count() === count($ids) && $classes->every(fn ($classe) =>
            $this->systems->normalize($classe->systeme_academique) === AcademicSystemNormalizer::BTS),
            409, 'Classe physique BTS hors année ou système.');

        $preuves = [];
        $lots = ['semestre1' => [$classe1, $s1], 'semestre2' => [$classe2, $s2]];
        // Ordre stable pour les dossiers orientés, sans prétendre établir
        // l'ordre global des verrous de tous les writers historiques.
        uasort($lots, static fn ($a, $b) => [$a[0], $a[1]['reference_id']] <=> [$b[0], $b[1]['reference_id']]);
        foreach ($lots as $periode => [$classe, $reference]) {
            $preuves[$periode] = $this->semestres->lire((int) $inscription->etudiant_id, $classe, $anneeId, $periode,
                $reference['reference_id'], $reference['approval_id'], $reference['empreinte']);
        }

        return [
            'scope' => 'stored_bts_two_semester_aggregates_only',
            'inscription_id' => $inscriptionId, 'annee_universitaire_id' => $anneeId,
            'source_parcours' => $carte['source_model'], 'inscription_origine_id' => $origine?->id,
            'etudiant_id' => (int) $inscription->etudiant_id,
            'classe_s1' => $classe1, 'classe_s2' => $classe2, 'oriente' => $classe1 !== $classe2,
            'semestre1' => $preuves['semestre1'], 'semestre2' => $preuves['semestre2'],
            'sources_notes_verifiees' => false, 'assiduite_verifiee' => false, 'decision_officielle' => false,
        ];
    }

    private function origineLegacy(ESBTPInscription $inscription, int $anneeId): ESBTPInscription
    {
        $origine = ESBTPInscription::query()->whereKey($inscription->inscription_origine_id)
            ->lockForUpdate()->first();
        abort_unless($origine && (int) $origine->etudiant_id === (int) $inscription->etudiant_id
            && (int) $origine->annee_universitaire_id === $anneeId
            && (int) $origine->niveau_id === (int) $inscription->niveau_id
            && $origine->status === 'terminée' && ! $origine->inscription_origine_id
            && ! $inscription->inscriptionSpecialisation, 409, 'Inscription origine legacy incohérente.');

        // Ne pas utiliser hasOne pour établir l'unicité : il cacherait une
        // seconde spécialisation. Deux lignes suffisent pour refuser.
        $enfants = ESBTPInscription::query()->where('inscription_origine_id', $origine->id)
            ->orderBy('id')->limit(2)->lockForUpdate()->get(['id']);
        abort_unless($enfants->count() === 1 && (int) $enfants->first()->id === (int) $inscription->id,
            409, 'Spécialisation legacy ambiguë.');
        abort_if($origine->phases()->lockForUpdate()->first() !== null, 409, 'Parcours legacy mixte.');

        $origine->load(['filiere', 'classe.filiere']);
        abort_unless($origine->filiere && $origine->filiere->isTroncCommun()
            && (int) $origine->filiere->semestres_tronc_commun === 1
            && $origine->classe && (int) $origine->classe->filiere_id === (int) $origine->filiere_id
            && $inscription->filiere && (int) $inscription->filiere->parent_id === (int) $origine->filiere_id
            && (int) $inscription->classe->filiere_id === (int) $inscription->filiere_id
            && (int) $origine->classe_id !== (int) $inscription->classe_id,
            409, 'Filières ou classes legacy incompatibles.');

        // Fournir au résolveur le lien vérifié plutôt que relire un hasOne.
        $origine->setRelation('inscriptionSpecialisation', $inscription);
        $inscription->setRelation('inscriptionOrigine', $origine);

        return $origine;
    }
}
