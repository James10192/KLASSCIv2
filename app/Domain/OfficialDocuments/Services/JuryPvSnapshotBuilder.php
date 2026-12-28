<?php

namespace App\Domain\OfficialDocuments\Services;

use App\Helpers\SettingsHelper;
use App\Models\User;
use App\Services\LMD\LmdAcademicRuleProfile;
use App\Services\LMD\VocabulaireStructure;
use Carbon\CarbonInterface;

class JuryPvSnapshotBuilder
{
    /**
     * Version du jeu de regles academiques grave dans le proces-verbal.
     *
     * v2 : les ponderations controle continu / examen terminal ne sont plus affirmees,
     * car elles n'entrent dans aucun calcul de note. Un PV conserve cinq ans ne doit
     * enoncer que des regles reellement appliquees.
     */
    /**
     * v3 — septembre 2026 : l'arithmétique de décision d'un jury ANNUEL change
     * (agrégation pondérée des semestres au lieu d'un bulletin unique), et
     * l'instantané gagne la motivation de chaque décision.
     *
     * Ce tampon est gravé sur des documents conservés cinq ans. Le laisser à
     * `v2` ferait porter le même numéro à deux jeux de règles différents, et
     * personne ne pourrait plus dire, devant un PV de 2026, lequel l'a produit.
     */
    /**
     * v4 — octobre 2026 : la pondération contrôle continu / examen entre dans la
     * moyenne d'un élément quand l'école l'active ; le PV la grave alors
     * (`ponderation_cc_examen`), et null quand elle ne s'applique pas.
     *
     * v5 — octobre 2026 : le plancher propre à une UE pour être compensable est
     * configurable et gravé avec le PV.
     */
    public const RULES_VERSION = 'lmd-academic-profile-v5';

    public function __construct(
        private readonly LmdAcademicRuleProfile $profile,
        private readonly VocabulaireStructure $vocabulaire,
    ) {}

    public function build(array $state, array $identity, User $actor, CarbonInterface $issuedAt): array
    {
        $jury = $state['jury'];
        $snapshot = [
            'schema' => 'lmd-jury-pv-snapshot-v2',
            'document' => ['reference' => $identity['reference'], 'version' => $identity['version'], 'number' => $identity['number']],
            'institution' => SettingsHelper::getSchoolInfo(),
            'jury' => $this->juryData($jury),
            // Nom des rangs de la structure LMD, gele comme le reste du PV.
            'vocabulary' => $this->vocabulaire->instantane(),
            'members' => $state['members']->map(fn ($member) => $this->memberData($member))->sortBy('user_id')->values()->all(),
            'decisions' => $state['decisions']->map(fn ($decision) => $this->decisionData($decision))->sortBy('student_id')->values()->all(),
            'grade_sheets' => $state['sheets']->map(fn ($sheet) => ['id' => $sheet->id, 'code' => $sheet->code, 'status' => $sheet->status->value, 'lock_version' => $sheet->lock_version])->sortBy('id')->values()->all(),
            'statistics' => $this->statistics($state['decisions']),
            'rules' => $this->rules(),
            'rules_origin' => 'settings_at_issuance_not_calculation_proof',
            'calculation_summary' => $this->calculationSummary($state['decisions']),
            'issuance' => ['actor_id' => $actor->id, 'actor_name' => $actor->name, 'issued_at' => $issuedAt->toIso8601String(), 'template_version' => 'lmd-jury-pv-v5', 'renderer_version' => 'dompdf-v2'],
        ];

        // L'empreinte rattache l'annexe interne au PV sans en publier le contenu.
        if (\Illuminate\Support\Facades\Schema::hasTable('lmd_harmonisations')) {
            $lignes = \Illuminate\Support\Facades\DB::table('lmd_harmonisations')
                ->where('jury_id', $jury->id)->where('statut', 'valide')->orderBy('id')->get();
            if ($lignes->isNotEmpty()) {
                $snapshot['harmonisation'] = ['count' => $lignes->count(),
                    'digest' => hash('sha256', $lignes->toJson(JSON_THROW_ON_ERROR))];
            }
        }

        return $this->canonicalize($snapshot);
    }

    public function canonicalJson(array $snapshot): string
    {
        return json_encode($this->canonicalize($snapshot), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function juryData($jury): array
    {
        // Le verrou de périmètre fournit la ligne brute, sans accesseurs Eloquent.
        $year = $jury->anneeUniversitaire;
        if ($year instanceof \stdClass) {
            $year = (new \App\Models\ESBTPAnneeUniversitaire)->setRawAttributes((array) $year, true);
        }

        return ['id' => $jury->id, 'label' => $jury->libelle, 'date' => $jury->date_jury?->toDateString(), 'observations' => $jury->observations, 'year' => ['id' => $jury->annee_universitaire_id, 'label' => $year?->display_name], 'session' => ['id' => $jury->session_id, 'label' => $jury->session?->libelle], 'parcours' => ['id' => $jury->parcours_id, 'label' => $jury->parcours?->name, 'code' => $jury->parcours?->code], 'class' => ['id' => $jury->classe_id, 'label' => $jury->classe?->name], 'semester' => $jury->semestre];
    }

    private function memberData($member): array
    {
        return ['id' => $member->id, 'user_id' => $member->user_id, 'name' => $member->user?->name, 'role' => $member->role, 'present' => (bool) $member->present, 'notes' => $member->notes, 'signed_at' => $member->signature_at?->toIso8601String(), 'signature_data' => $member->signature_data, 'signature_ip_digest' => $member->signature_ip ? hash('sha256', $member->signature_ip) : null];
    }

    private function decisionData($decision): array
    {
        $student = $decision->etudiant;
        return ['id' => $decision->id, 'student_id' => $decision->etudiant_id, 'matricule' => $student?->matricule, 'last_name' => $student?->nom, 'first_names' => $student?->prenoms, 'bulletin_id' => $decision->bulletin_id, 'automatic_decision' => $decision->decision_auto, 'decision' => $decision->decision, 'mention' => $decision->mention, 'average' => $decision->moyenne_generale, 'credits' => $decision->credits_obtenus, 'expected_credits' => $decision->credits_attendus, 'overridden' => (bool) $decision->override_par_jury, 'override_reason' => $decision->motif_override, 'vote' => $decision->vote_resultat,
            // La motivation du calcul, gravée avec la décision. Un procès-verbal
            // qui dit « ajourné » sans dire pourquoi se conteste mal : la raison
            // existait, elle était jetée avant d'arriver jusqu'ici.
            //
            // `?? []` et non l'absence de clé : l'instantané est canonicalisé
            // puis empreinté en SHA-256, et une clé qui apparaît ou disparaît
            // selon les données rendrait deux PV incomparables.
            'reasons' => $decision->raisons ?? [],
            'calculation_proof' => $decision->academic_calculation_proof ?? null];
    }

    /** Synthèse des seules traces persistées ; jamais un rapprochement avec les réglages actuels. */
    private function calculationSummary($decisions): array
    {
        $summary = ['approved' => 0, 'current' => 0, 'untraced' => 0,
            'aggregate_verified' => 0, 'generation_verified' => 0, 'policies' => []];
        $policies = [];
        foreach ($decisions as $decision) {
            $proof = $decision->academic_calculation_proof;
            $source = $proof['source'] ?? null;
            if (! in_array($source, ['approved_jury_policy', 'approved_annual_jury_policy', 'current_jury_policy'], true)
                || ! is_numeric($proof['validation_threshold'] ?? null)
                || ! is_numeric($proof['eliminatory_grade'] ?? null)) {
                $summary['untraced']++;
                continue;
            }
            $annual = $source === 'approved_annual_jury_policy';
            $approved = $annual || $source === 'approved_jury_policy';
            $summary[$approved ? 'approved' : 'current']++;
            if ($approved && (($proof['aggregate_verification']['source'] ?? null) === 'retained_effective_ecue_arithmetic'
                || ($annual && count($proof['semester_evidence'] ?? []) === 2 && collect($proof['semester_evidence'])->every(fn ($p) => ($p['aggregate_verification']['source'] ?? null) === 'retained_effective_ecue_arithmetic')))) {
                $summary['aggregate_verified']++;
            }
            if ($approved && ($proof['bulletin_generation_verified'] ?? false) === true
                && (! $annual || (count($proof['semester_evidence'] ?? []) === 2
                    && collect($proof['semester_evidence'])->every(fn ($p) => ($p['bulletin_generation_verified'] ?? false) === true)))) {
                $summary['generation_verified']++;
            }
            $policy = [
                'source' => $source,
                'reference_id' => $approved ? ($proof['reference_id'] ?? null) : null,
                'approval_id' => $approved ? ($proof['approval_id'] ?? null) : null,
                'empreinte' => $approved ? ($proof['empreinte'] ?? null) : null,
                'validation' => (float) $proof['validation_threshold'],
                'eliminatoire' => (float) $proof['eliminatory_grade'],
            ];
            if ($annual) {
                $policy['references'] = $proof['references'];
            }
            $key = json_encode($policy, JSON_THROW_ON_ERROR);
            if (! isset($policies[$key])) {
                $policies[$key] = $policy + ['effectif' => 0];
            }
            $policies[$key]['effectif']++;
        }
        ksort($policies, SORT_STRING);
        $summary['policies'] = array_values($policies);

        return $summary;
    }

    private function rules(): array
    {
        // N'inscrire ici que les regles qui pilotent reellement une decision de jury.
        return [
            'profile_version' => self::RULES_VERSION,
            'validation_threshold' => $this->profile->validationThreshold(),
            'eliminatory_grade' => $this->profile->eliminatoryGrade(),
            'inter_ue_compensation' => $this->profile->interUeCompensationEnabled(),
            'inter_ue_compensation_minimum' => $this->profile->interUeCompensationMinimum(),
            'intra_ue_compensation' => $this->profile->intraUeCompensationEnabled(),
            'mention_thresholds' => $this->profile->mentionThresholds(),
            'expected_credits' => $this->profile->expectedCreditsPerSemester(),
            'ponderation_cc_examen' => $this->profile->ponderationGravee(),
        ];
    }

    private function statistics($decisions): array
    {
        $result = ['total' => $decisions->count(), 'overrides' => $decisions->where('override_par_jury', true)->count(), 'average' => $decisions->whereNotNull('moyenne_generale')->avg('moyenne_generale'), 'decisions' => []];
        foreach (\App\Models\ESBTPLMDJuryDecision::DECISIONS as $decision) $result['decisions'][$decision] = $decisions->where('decision', $decision)->count();
        return $result;
    }

    private function canonicalize(array $value): array
    {
        foreach ($value as $key => $item) if (is_array($item)) $value[$key] = $this->canonicalize($item);
        if (! array_is_list($value)) ksort($value, SORT_STRING);
        return $value;
    }
}