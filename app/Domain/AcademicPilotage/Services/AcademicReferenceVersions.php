<?php

declare(strict_types=1);

namespace App\Domain\AcademicPilotage\Services;

use App\Helpers\SettingsHelper;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPConfigMatiere;
use App\Models\ESBTPMatiereCoefficient;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPRegleAcademique;
use App\Services\AppreciationScaleService;
use App\Services\BtsBulletinPolicy;
use App\Services\LMD\LmdJuryDecisionPolicy;
use App\Services\BulletinService;
use App\Services\Reinscription\BtsHistoricalDecisionPolicy;
use App\Services\LMD\ClassesAnnuelles;
use App\Services\LMD\LmdAcademicRuleProfile;
use App\Services\LMD\LmdUeAcquisitionPolicy;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/** Première référence conservée, explicite et non rétroactive. */
final class AcademicReferenceVersions
{
    public function __construct(
        private readonly ExpectedSubjectsResolver $expected,
        private readonly AcademicPeriodNormalizer $periods,
        private readonly AcademicSystemNormalizer $systems,
        private readonly LmdAcademicRuleProfile $lmd,
    ) {}

    public function capturer(
        int $classeId, int $anneeId, string $periode, string $motif,
        ?int $referencePrecedente = null, ?string $justificatifValidation = null
    ): int
    {
        $periode = $this->periods->normalize($periode);
        $semestre = $this->periods->semesterNumber($periode);
        $motif = trim($motif);
        if ($semestre === null || $motif === '' || mb_strlen($motif) > 500) {
            throw new InvalidArgumentException('Semestre et motif explicite de 1 à 500 caractères requis.');
        }

        $justificatifValidation = trim((string) $justificatifValidation);
        if (($referencePrecedente !== null && ($referencePrecedente < 1 || $justificatifValidation === '' || mb_strlen($justificatifValidation) > 500))
            || ($referencePrecedente === null && $justificatifValidation !== '')) {
            throw new InvalidArgumentException('Une révision exige la référence précédente et un justificatif de validation de 1 à 500 caractères.');
        }

        return DB::transaction(function () use ($classeId, $anneeId, $periode, $semestre, $motif, $referencePrecedente, $justificatifValidation): int {
            $annee = ESBTPAnneeUniversitaire::whereKey($anneeId)->lockForUpdate()->firstOrFail();
            // Aucun backfill d'une année clôturée avec les données actuelles.
            if (! $annee->is_current || ! $annee->start_date || ! $annee->end_date
                || $annee->start_date->gt(today()) || $annee->estTerminee()) {
                throw new InvalidArgumentException('Capture autorisée uniquement pendant l’année universitaire courante.');
            }
            $classe = ESBTPClasse::whereKey($classeId)->lockForUpdate()->firstOrFail();
            if (! ClassesAnnuelles::correspond($classe, $anneeId)) {
                throw new InvalidArgumentException('La classe ne correspond pas à cette année.');
            }
            $systeme = $this->systems->normalize($classe->systeme_academique);
            $semestres = $systeme === AcademicSystemNormalizer::LMD ? $classe->getSemestresLMD() : [1, 2];
            if (! in_array($semestre, array_map('intval', $semestres), true)) {
                throw new InvalidArgumentException('Semestre hors du cursus de la classe.');
            }
            $attendu = $this->expected->forClasse($classe, $periode, true);
            if (! $attendu['maquette_renseignee'] || $attendu['subjects']->isEmpty()) {
                throw new RuntimeException('Maquette absente, partielle ou vide : capture refusée.');
            }

            $bts = $systeme === AcademicSystemNormalizer::BTS
                ? $this->coefficientsBts($classe, $anneeId, $periode, $attendu['subjects']->pluck('id')->all()) : [];
            $contenu = [
                'schema' => 1,
                'subjects' => $attendu['subjects']->map(fn (ESBTPMatiere $m) => [
                    'id' => (int) $m->id, 'name' => (string) $m->name, 'code' => $m->code,
                    'ue_libelle' => $m->getAttribute('ue_libelle'),
                ] + ($systeme === AcademicSystemNormalizer::LMD
                    ? ['reference_lmd' => $m->getAttribute('reference_lmd')]
                    : ['reference_bts' => $bts[(int) $m->id]]))->sortBy('id')->values()->all(),
                'regles_observees' => $this->regles($classe, $systeme),
            ];
            $json = json_encode($contenu, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $empreinte = hash('sha256', $json);
            $cle = ['classe_id' => $classeId, 'annee_universitaire_id' => $anneeId, 'periode' => $periode];
            $ancienne = DB::table('esbtp_academic_reference_versions')->where($cle)
                ->orderByDesc('version')->lockForUpdate()->first(['id', 'version', 'systeme', 'empreinte']);
            if ($referencePrecedente !== null && (! $ancienne || (int) $ancienne->id !== $referencePrecedente)) {
                throw new RuntimeException('La référence précédente ne correspond plus à la dernière version de ce périmètre.');
            }
            if ($ancienne) {
                if ($ancienne->systeme !== $systeme) {
                    throw new RuntimeException('Le système académique a changé : révision refusée.');
                }
                if (hash_equals($ancienne->empreinte, $empreinte)) {
                    return (int) $ancienne->id;
                }
                if ($referencePrecedente === null) {
                    throw new RuntimeException('Une référence différente est déjà conservée. Révision explicite nécessaire ; aucun écrasement.');
                }
            }

            return (int) DB::table('esbtp_academic_reference_versions')->insertGetId($cle + [
                'systeme' => $systeme, 'contenu' => $json, 'empreinte' => $empreinte,
                'motif' => $motif, 'capturee_le' => now(),
                'version' => $ancienne ? (int) $ancienne->version + 1 : 1,
                'reference_precedente_id' => $referencePrecedente,
                'justificatif_validation' => $referencePrecedente === null ? null : $justificatifValidation,
            ]);
        });
    }

    public function pourCouverture(ESBTPClasse $classe, int $anneeId, string $periode, ?int $referenceId = null): array
    {
        $periode = $this->periods->normalize($periode);
        $semestre = $this->periods->semesterNumber($periode);
        $systeme = $this->systems->normalize($classe->systeme_academique);
        $reference = DB::table('esbtp_academic_reference_versions')->where([
            'classe_id' => $classe->id, 'annee_universitaire_id' => $anneeId, 'periode' => $periode,
        ])->when($referenceId !== null, fn ($q) => $q->where('id', $referenceId))
            ->orderByDesc('version')->first(['id', 'version', 'systeme', 'contenu', 'capturee_le']);
        if (! $reference) {
            if ($referenceId !== null) {
                throw new RuntimeException('Référence historique absente ou hors périmètre.');
            }

            return $this->expected->forClasse($classe, $periode);
        }
        if ($reference->systeme !== $systeme) {
            throw new RuntimeException('Système académique différent de la référence conservée.');
        }
        $contenu = json_decode($reference->contenu, true, 512, JSON_THROW_ON_ERROR);
        if (($contenu['schema'] ?? null) !== 1 || empty($contenu['subjects'])) {
            throw new RuntimeException('Référence académique illisible.');
        }

        // Pas de lecture SQL par matière et pas de réinterprétation du catalogue.
        return [
            'subjects' => collect($contenu['subjects'])->map(fn (array $m) => (new ESBTPMatiere)->forceFill($m)),
            'maquette_renseignee' => true, 'maquette_etat' => 'complet',
            'semestre' => $semestre, 'systeme' => $systeme,
            'reference_id' => (int) $reference->id,
            'reference_version' => (int) $reference->version,
            'reference_capturee_le' => $reference->capturee_le,
            'regles_lmd_conservees' => $systeme === AcademicSystemNormalizer::LMD
                ? self::reglesLmdPourCalcul($contenu['regles_observees'] ?? []) : null,
        ];
    }

    /**
     * Politique historique explicite, sans lecture des réglages actuels.
     * Ne lie pas implicitement un bulletin ou un jury à la dernière capture.
     */
    public function politiqueAcquisitionLmd(int $classeId, int $anneeId, string $periode, int $referenceId): LmdUeAcquisitionPolicy
    {
        $periode = $this->periods->normalize($periode);
        if ($this->periods->semesterNumber($periode) === null || $referenceId < 1) {
            throw new InvalidArgumentException('Semestre et référence explicite requis.');
        }

        $reference = DB::table('esbtp_academic_reference_versions')->where([
            'id' => $referenceId, 'classe_id' => $classeId, 'annee_universitaire_id' => $anneeId,
            'periode' => $periode, 'systeme' => AcademicSystemNormalizer::LMD,
        ])->first(['contenu']);
        if (! $reference) {
            throw new RuntimeException('Référence LMD absente ou hors périmètre.');
        }

        // MySQL JSON peut réordonner/reformater l'objet. L'empreinte V1
        // de capture n'est pas une signature vérifiable des octets relus.
        $contenu = json_decode($reference->contenu, true, 512, JSON_THROW_ON_ERROR);
        if (($contenu['schema'] ?? null) !== 1 || ! is_array($contenu['regles_observees'] ?? null)) {
            throw new RuntimeException('Règles LMD conservées illisibles.');
        }

        return LmdUeAcquisitionPolicy::depuisReference($contenu['regles_observees']);
    }

    /** Simulation semestrielle : aucune association implicite au jury annuel. */
    public function politiqueJuryLmd(int $classeId, int $anneeId, string $periode, int $referenceId): LmdJuryDecisionPolicy
    {
        $periode = $this->periods->normalize($periode);
        if ($this->periods->semesterNumber($periode) === null || $referenceId < 1) {
            throw new InvalidArgumentException('Semestre et référence LMD explicite requis.');
        }
        $reference = DB::table('esbtp_academic_reference_versions')->where([
            'id' => $referenceId, 'classe_id' => $classeId, 'annee_universitaire_id' => $anneeId,
            'periode' => $periode, 'systeme' => AcademicSystemNormalizer::LMD,
        ])->first(['contenu']);
        if (! $reference) {
            throw new RuntimeException('Référence de jury LMD absente ou hors périmètre.');
        }
        $contenu = json_decode($reference->contenu, true, 512, JSON_THROW_ON_ERROR);
        if (($contenu['schema'] ?? null) !== 1 || ! is_array($contenu['regles_observees'] ?? null)) {
            throw new RuntimeException('Règles de jury LMD conservées illisibles.');
        }

        return LmdJuryDecisionPolicy::depuisReference($contenu['regles_observees']);
    }

    /** Rejouer une politique explicite de fin d'année, jamais la dernière par défaut. */
    public function politiqueDecisionBts(int $classeId, int $anneeId, int $referenceId): BtsHistoricalDecisionPolicy
    {
        if ($referenceId < 1) {
            throw new InvalidArgumentException('Référence BTS explicite requise.');
        }
        $reference = DB::table('esbtp_academic_reference_versions')->where([
            'id' => $referenceId, 'classe_id' => $classeId, 'annee_universitaire_id' => $anneeId,
            'periode' => 'semestre2', 'systeme' => AcademicSystemNormalizer::BTS,
        ])->first(['contenu']);
        if (! $reference) {
            throw new RuntimeException('Référence BTS de semestre 2 absente ou hors périmètre.');
        }
        $contenu = json_decode($reference->contenu, true, 512, JSON_THROW_ON_ERROR);
        if (($contenu['schema'] ?? null) !== 1 || ! is_array($contenu['regles_observees'] ?? null)) {
            throw new RuntimeException('Règles BTS conservées illisibles.');
        }

        return BtsHistoricalDecisionPolicy::depuisReference($contenu['regles_observees']);
    }

    /** Un ancien instantané partiel ne doit pas mélanger règles anciennes et actuelles. */
    private static function reglesLmdPourCalcul(array $regles): ?array
    {
        if (! array_key_exists('ponderation', $regles) || ! is_bool($regles['rattrapage_replace'] ?? null)) {
            return null;
        }
        $poids = $regles['ponderation'];
        if ($poids !== null && (! is_array($poids) || ! is_numeric($poids['cc'] ?? null) || ! is_numeric($poids['examen'] ?? null))) {
            throw new RuntimeException('Pondération LMD conservée invalide.');
        }

        return ['ponderation' => $poids, 'rattrapage_replace' => $regles['rattrapage_replace']];
    }

    /**
     * Sources observées pour la classe physique du semestre. Deux lectures
     * par lot, aucune lecture par matière ou étudiant. Ne pas assimiler ce
     * relevé à un coefficient personnalisé d'un parcours individuel.
     */
    private function coefficientsBts(ESBTPClasse $classe, int $annee, string $periode, array $ids): array
    {
        $autrePeriode = $periode === 'semestre1' ? 'semestre2' : 'semestre1';
        $resultat = [];
        foreach (array_chunk($ids, 100) as $lot) {
            $locales = ESBTPConfigMatiere::query()->where('classe_id', $classe->id)
                ->where('annee_universitaire_id', $annee)->where('periode', $periode)
                ->whereIn('matiere_id', $lot)->get(['id', 'matiere_id', 'config'])->groupBy('matiere_id');
            $coefficients = ESBTPMatiereCoefficient::query()->where('filiere_id', $classe->filiere_id)
                ->where('niveau_etude_id', $classe->niveau_etude_id)->where('annee_universitaire_id', $annee)
                ->whereIn('periode', [$periode, $autrePeriode])->whereIn('matiere_id', $lot)
                ->get(['id', 'matiere_id', 'periode', 'coefficient'])->groupBy('matiere_id');

            foreach ($lot as $id) {
                $loc = $locales->get($id, collect());
                $coef = $coefficients->get($id, collect());
                $direct = $coef->where('periode', $periode);
                $repli = $coef->where('periode', $autrePeriode);
                if ($loc->count() > 1 || $direct->count() > 1 || $repli->count() > 1) {
                    throw new RuntimeException('Sources de coefficients BTS ambiguës : vérifier le paramétrage avant capture.');
                }

                $config = $loc->first()?->config;
                // Même décodage que resolveMatiereTypeFormation : seul un
                // classement local explicite prime sur le JSON individuel.
                $cfg = is_string($config) ? json_decode($config, true) : $config;
                $bloc = match (is_array($cfg) ? ($cfg['type'] ?? null) : null) {
                    'general', 'generale' => 'generale',
                    'technique', 'technologique_professionnelle' => 'technologique_professionnelle',
                    default => null,
                };
                $local = ESBTPConfigMatiere::coefficientDepuisConfig($config);
                $courant = $direct->first()?->coefficient;
                $alternatif = $repli->first()?->coefficient;
                $valeur = $local ?? $courant ?? $alternatif;
                $resultat[(int) $id] = [
                    'coefficient_local' => $local,
                    'bloc_classe_explicite' => $bloc,
                    'coefficient_filiere' => $courant === null ? null : (float) $courant,
                    'coefficient_autre_semestre' => $alternatif === null ? null : (float) $alternatif,
                    'coefficient_classe' => $valeur === null ? null : (float) $valeur,
                    'origine' => $local !== null ? 'classe' : ($courant !== null ? 'filiere_semestre' : ($alternatif !== null ? 'autre_semestre' : 'manquant')),
                ];
            }
        }

        return $resultat;
    }

    private function regles(ESBTPClasse $classe, string $systeme): array
    {
        if ($systeme === AcademicSystemNormalizer::LMD) {
            return [
                'validation' => $this->lmd->validationThreshold(),
                'eliminatoire' => $this->lmd->eliminatoryGrade(),
                'bareme_mentions' => app(AppreciationScaleService::class)->scale('lmd'),
                'compensation_inter_ue' => $this->lmd->interUeCompensationEnabled(),
                'minimum_inter_ue' => $this->lmd->interUeCompensationMinimum(),
                'compensation_intra_ue' => $this->lmd->intraUeCompensationEnabled(),
                'ponderation' => $this->lmd->ponderationGravee(),
                'rattrapage' => $this->lmd->rattrapageScope(),
                'rattrapage_replace' => (bool) SettingsHelper::get('lmd_rattrapage_replace', false),
                'credits_semestre' => $this->lmd->expectedCreditsPerSemester(),
            ];
        }

        $regle = ESBTPRegleAcademique::getRegleForNiveauFiliere($classe->niveau?->name ?? '', $classe->filiere?->name ?? '')
            ?? ESBTPRegleAcademique::where('niveau', '')->where('filiere', '')->where('actif', true)->first();

        // Capturer les poids effectifs du service canonique, pas des défauts
        // supposés. Les paramètres de conseil sont lus comme au bulletin.
        $niveau = (int) ($classe->niveau?->year ?? 0);
        $conseil = null;
        if (in_array($niveau, [1, 2], true)) {
            $poids = app(BulletinService::class)->getSemesterWeights($classe);
            $prefixe = "bulletin_bts{$niveau}_council_";
            $parametres = [];
            foreach (['mode', 'threshold', 'below_text', 'at_or_above_text', 'fixed_text', 'average_source'] as $cle) {
                $parametres[$prefixe.$cle] = SettingsHelper::get($prefixe.$cle);
            }
            $conseil = [
                'niveau' => $niveau,
                'poids' => ['semester1' => (float) $poids['semester1'], 'semester2' => (float) $poids['semester2']],
                'source' => BtsBulletinPolicy::councilAverageSource($niveau, $parametres),
                'inclure_s1_tronc_commun' => SettingsHelper::drapeau('tronc_commun_mga_include_s1', true),
                'mode' => $parametres[$prefixe.'mode'] ?? 'manual',
                'seuil' => (float) ($parametres[$prefixe.'threshold'] ?? 10),
                'texte_sous_seuil' => $parametres[$prefixe.'below_text'],
                'texte_au_seuil' => $parametres[$prefixe.'at_or_above_text'],
                'texte_fixe' => $parametres[$prefixe.'fixed_text'],
            ];
        }

        return [
            'conseil_bts' => $conseil,
            'mode_moyenne' => SettingsHelper::get('bulletin_moyenne_mode', 'ponderee'),
            'assiduite' => [
                'active' => app(BulletinService::class)->isAttendanceNoteEnabled(),
                'bareme' => app(BulletinService::class)->getAttendanceNoteRule()->toArray(),
            ],
            'coef_bloc_general' => (float) SettingsHelper::get('bulletin_bloc_general_coef', 1),
            'coef_bloc_professionnel' => (float) SettingsHelper::get('bulletin_bloc_professionnel_coef', 1),
            'regle_passage_configuree' => $regle?->only(['id', 'niveau', 'filiere', 'moyenne_passage', 'moyenne_rattrapage',
                'max_matieres_rattrapage', 'autoriser_redoublement', 'max_redoublements', 'conditions_speciales', 'actif']),
        ];
    }
}
