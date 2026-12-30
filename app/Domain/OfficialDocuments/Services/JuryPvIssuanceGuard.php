<?php

namespace App\Domain\OfficialDocuments\Services;

use App\Domain\AcademicPilotage\Enums\GradeSheetStatus;
use App\Domain\AcademicPilotage\Models\GradeSheet;
use App\Domain\OfficialDocuments\Exceptions\JuryPvNotIssuableException;
use App\Domain\OfficialDocuments\Models\OfficialDocument;
use App\Helpers\SettingsHelper;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPInscription;
use App\Models\ESBTPLMDBulletin;
use App\Models\ESBTPLMDJury;
use App\Models\ESBTPLMDJuryDecision;
use App\Models\ESBTPLMDResultatECUE;
use App\Models\User;
use App\Services\LMD\AgregatDeLaPeriode;
use App\Services\LMD\ApprovedJuryEvidence;
use App\Services\LMD\ApprovedAnnualJuryEvidence;
use App\Services\JuryDeliberationService;
use App\Services\LMD\LmdRetainedAggregateVerifier;
use App\Services\LMD\LmdGenerationTraceCheck;
use App\Services\LMD\LmdGenerationSourceFreshness;
use App\Services\LMDBulletinService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class JuryPvIssuanceGuard
{
    public function assertIssuable(int $juryId, bool $rectification = false): array
    {
        $jury = ESBTPLMDJury::query()->lockForUpdate()->findOrFail($juryId);
        $this->assertJuryStatus($jury, $rectification);
        $state = $this->charger($jury);
        $reasons = array_merge(...array_values($this->raisonsParEtapeDeLEtat($state)));

        if ($reasons !== []) {
            throw new JuryPvNotIssuableException($reasons);
        }

        $jury->setRelation('membres', $state['members']->load('user'));
        $jury->setRelation('decisions', $state['decisions']->load('etudiant'));

        return $state;
    }

    /**
     * Un PV sous référence approuvée ne permet pas de publier des résultats
     * qui ont changé entre l'émission et la publication.
     * Le consommateur détient déjà le verrou du jury et du document.
     */
    public function assertApprovedPublication(ESBTPLMDJury $jury, OfficialDocument $document): void
    {
        $scellees = collect($document->snapshot['decisions'] ?? []);
        if (! $scellees->contains(fn ($d) => in_array($d['calculation_proof']['source'] ?? null, ['approved_jury_policy', ApprovedAnnualJuryEvidence::SOURCE], true))) {
            return;
        }
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('La publication exige une transaction.');
        }
        $state = $this->charger($jury);
        $reasons = array_merge(...array_values($this->raisonsParEtapeDeLEtat($state)));
        $parEtudiant = $scellees->keyBy('student_id');
        if ($parEtudiant->count() !== $scellees->count() || $parEtudiant->count() !== $state['decisions']->count()) {
            $reasons[] = 'La cohorte du PV ne correspond plus aux décisions à publier.';
        }
        foreach ($state['decisions'] as $decision) {
            $gelee = $parEtudiant->get($decision->etudiant_id);
            if (! $decision->locked || ! $gelee
                || (int) $gelee['id'] !== (int) $decision->id
                || (int) $gelee['bulletin_id'] !== (int) $decision->bulletin_id
                || $gelee['automatic_decision'] !== $decision->decision_auto
                || $gelee['decision'] !== $decision->decision
                || $gelee['mention'] !== $decision->mention
                || ! AgregatDeLaPeriode::moyennesConcordent(
                    $gelee['average'] === null ? null : (float) $gelee['average'],
                    $decision->moyenne_generale === null ? null : (float) $decision->moyenne_generale
                )
                || (int) $gelee['credits'] !== (int) $decision->credits_obtenus
                || (int) $gelee['expected_credits'] !== (int) $decision->credits_attendus
                || (bool) $gelee['overridden'] !== (bool) $decision->override_par_jury
                || $gelee['override_reason'] !== $decision->motif_override
                || $gelee['vote'] !== $decision->vote_resultat
                || ($gelee['calculation_proof'] ?? null) != $decision->academic_calculation_proof
                || ($gelee['reasons'] ?? []) != ($decision->raisons ?? [])) {
                $reasons[] = 'Les décisions ne correspondent plus au PV scellé. Une rectification est obligatoire.';
                break;
            }
        }
        if ($reasons !== []) {
            throw new JuryPvNotIssuableException(array_values(array_unique($reasons)));
        }
    }

    /**
     * Ce qui manque avant l'émission, rangé par étape de préparation.
     *
     * Les mêmes contrôles que l'émission, aux mêmes verrous : l'écran ne peut
     * pas annoncer « prêt » un jury que l'émission refuserait. La seule
     * différence est l'état du jury, rendu comme un motif de l'étape
     * « décisions » au lieu d'interrompre le contrôle : un jury en préparation
     * doit voir aussi tout ce qui lui manque ailleurs.
     *
     * @return array{notes: list<string>, composition: list<string>, decisions: list<string>, signatures: list<string>}
     */
    public function raisonsParEtape(ESBTPLMDJury $jury): array
    {
        return DB::transaction(function () use ($jury): array {
            $locked = ESBTPLMDJury::query()->lockForUpdate()->findOrFail($jury->id);
            $groupes = $this->raisonsParEtapeDeLEtat($this->charger($locked));
            $statut = $this->raisonDeStatut($locked, false);
            if ($statut !== null) {
                array_unshift($groupes['decisions'], $statut === self::STATUT_PREPARATION
                    ? 'La délibération n’est pas ouverte : lancez « Appliquer décisions auto ».'
                    : $statut);
            }

            return $groupes;
        });
    }

    public function readiness(ESBTPLMDJury $jury): array
    {
        try {
            $groupes = $this->raisonsParEtape($jury);
        } catch (\LogicException $exception) {
            return ['ok' => false, 'grade_sheets_count' => 0, 'reasons' => [$exception->getMessage()], 'etapes' => []];
        }
        $reasons = array_merge(...array_values($groupes));

        return [
            'ok' => $reasons === [],
            'grade_sheets_count' => $reasons === [] ? $this->gradeSheetQuery($jury)->count() : 0,
            'reasons' => $reasons,
            'etapes' => app(PreparationDuJury::class)->etapes($groupes),
        ];
    }

    private const STATUT_PREPARATION = 'La première émission du PV exige un jury en cours.';

    private function assertJuryStatus(ESBTPLMDJury $jury, bool $rectification): void
    {
        $raison = $this->raisonDeStatut($jury, $rectification);
        if ($raison !== null) {
            throw new \LogicException($raison);
        }
    }

    private function raisonDeStatut(ESBTPLMDJury $jury, bool $rectification): ?string
    {
        $hasPriorDocument = OfficialDocument::query()
            ->where('document_type', OfficialDocument::TYPE_LMD_JURY_PV)
            ->where('source_type', ESBTPLMDJury::class)
            ->where('source_id', $jury->id)
            ->exists();

        if (! $hasPriorDocument && $jury->status !== 'en_cours') {
            return self::STATUT_PREPARATION;
        }

        if ($hasPriorDocument && in_array($jury->status, ['publie', 'archive'], true) && ! $rectification) {
            return 'Une rectification atomique est requise pour ce jury publié ou archivé.';
        }

        return null;
    }

    /** @return array{jury: ESBTPLMDJury, members: Collection, decisions: Collection, bulletins: Collection, sheets: Collection} */
    private function charger(ESBTPLMDJury $jury): array
    {
        $this->lockScopeLabels($jury);
        $members = $jury->membres()->orderBy('id')->lockForUpdate()->get();
        $decisions = $jury->decisions()->orderBy('id')->lockForUpdate()->get();
        $reference = null;
        $annuel = null;
        $referenceReasons = [];
        try {
            $selectionAnnuelle = ApprovedAnnualJuryEvidence::selection($decisions);
            if ($selectionAnnuelle !== null) {
                $annuel = ApprovedAnnualJuryEvidence::charger($jury, $selectionAnnuelle);
            } else {
                $selection = ApprovedJuryEvidence::selection($decisions);
                if ($selection !== null) {
                    $reference = ApprovedJuryEvidence::politique($jury, $selection);
                }
            }
        } catch (HttpExceptionInterface | \LogicException $exception) {
            $referenceReasons[] = 'Référence approuvée non utilisable : '.$exception->getMessage();
        } catch (\RuntimeException $exception) {
            if ($exception instanceof \Illuminate\Database\QueryException) {
                throw $exception;
            }
            $referenceReasons[] = 'La politique académique approuvée ne peut pas être relue.';
        }
        // Même périmètre que le calcul : les inscrits actifs ne disparaissent
        // pas de la cohorte parce qu'un bulletin n'a pas encore été généré.
        $inscrits = $jury->classe_id
            ? ESBTPInscription::query()->where('classe_id', $jury->classe_id)
                ->where('annee_universitaire_id', $jury->annee_universitaire_id)
                ->where('status', 'active')->whereHas('etudiant')->orderBy('id')->lockForUpdate()->pluck('etudiant_id')
            : collect();
        $bulletins = ESBTPLMDBulletin::query()->forJury($jury)->orderBy('etudiant_id')->lockForUpdate()->get();
        $sheets = $this->gradeSheetQuery($jury)->orderBy('id')->lockForUpdate()->get();
        $this->lockIdentities($members, $decisions);

        return compact('jury', 'members', 'decisions', 'bulletins', 'sheets', 'reference', 'referenceReasons', 'inscrits', 'annuel');
    }

    private function raisonsParEtapeDeLEtat(array $state): array
    {
        return [
            'notes' => array_merge($this->classeReasons($state['jury']), $this->gradeSheetReasons($state['sheets']),
                $state['annuel'] === null ? [] : $this->annualGradeSheetReasons($state['sheets'], $state['annuel']['semestres'])),
            'composition' => $this->quorumReasons($state['members']),
            'decisions' => array_merge(
                \Illuminate\Support\Facades\Schema::hasTable('lmd_harmonisations')
                    && DB::table('lmd_harmonisations')->where('jury_id', $state['jury']->id)->where('statut', 'brouillon')->exists()
                    ? ['Validez ou annulez les propositions d’harmonisation avant de clôturer ce jury.'] : [],
                $this->cohortReasons($state['bulletins'], $state['decisions'], $state['inscrits']),
                $this->concordanceReasons($state['bulletins'], $state['decisions']),
                $state['referenceReasons'],
                $state['referenceReasons'] !== [] ? [] : ($state['annuel'] !== null
                    ? $this->annualEvidenceReasons($state) : $this->approvedEvidenceReasons($state['bulletins'], $state['decisions'], $state['reference'])),
            ),
            'signatures' => $this->signatureReasons($state['members']),
        ];
    }

    /**
     * Un jury rattaché à une classe BTS n'aura jamais d'étudiant : ses
     * bulletins et ses feuilles de notes ne sont pas LMD. Le dire nommément
     * évite de chercher pourquoi « la cohorte est vide ».
     */
    private function classeReasons(ESBTPLMDJury $jury): array
    {
        $classe = $jury->getRelation('classe');
        $systeme = $classe->systeme_academique ?? null;

        return $systeme !== null && $systeme !== 'LMD'
            ? [sprintf('La classe « %s » n’est pas une classe LMD : rattachez le jury à une classe de Licence ou de Master.', $classe->name ?? '')]
            : [];
    }

    private function gradeSheetQuery(ESBTPLMDJury $jury)
    {
        return GradeSheet::query()->where('academic_system', 'LMD')
            ->where('annee_universitaire_id', $jury->annee_universitaire_id)
            ->where('status', '!=', GradeSheetStatus::CANCELLED->value)
            ->when($jury->classe_id, fn ($query, $id) => $query->where('classe_id', $id))
            ->when($jury->semestre, fn ($query, $semester) => $query->where('semester', $semester))
            ->when(
                ! $jury->classe_id && $jury->parcours_id,
                fn ($query) => $query->whereHas(
                    'classe',
                    fn ($classes) => $classes->where('parcours_id', $jury->parcours_id),
                ),
            );
    }

    private function lockIdentities(Collection $members, Collection $decisions): void
    {
        User::query()->whereIn('id', $members->pluck('user_id'))->lockForUpdate()->get();
        ESBTPEtudiant::query()->whereIn('id', $decisions->pluck('etudiant_id'))->lockForUpdate()->get();
    }

    private function lockScopeLabels(ESBTPLMDJury $jury): void
    {
        $relations = [
            'anneeUniversitaire' => ['esbtp_annee_universitaires', $jury->annee_universitaire_id],
            'session' => ['esbtp_lmd_sessions', $jury->session_id],
            'parcours' => ['esbtp_lmd_parcours', $jury->parcours_id],
            'classe' => ['esbtp_classes', $jury->classe_id],
        ];

        foreach ($relations as $name => [$table, $id]) {
            $value = $id ? DB::table($table)->where('id', $id)->lockForUpdate()->first() : null;
            $jury->setRelation($name, $value);
        }
    }

    private function quorumReasons(Collection $members): array
    {
        $present = $members->where('present', true);
        $reasons = [];

        if ($present->count() < (int) SettingsHelper::get('lmd_jury_quorum_min', 2)) {
            $reasons[] = 'Le quorum minimal n’est pas atteint.';
        }
        if (! $present->contains('role', 'president')) {
            $reasons[] = 'Le président du jury doit être présent.';
        }
        if ($present->where('role', 'assesseur')->count() < (int) SettingsHelper::get('lmd_jury_quorum_assesseurs_min', 1)) {
            $reasons[] = 'Le nombre minimal d’assesseurs présents n’est pas atteint.';
        }

        return $reasons;
    }

    private function signatureReasons(Collection $members): array
    {
        if (! filter_var(SettingsHelper::get('lmd_jury_signature_required', true), FILTER_VALIDATE_BOOL)) {
            return [];
        }

        return $members->where('present', true)->contains(fn ($member) => ! $member->hasSigned())
            ? ['Tous les membres présents doivent signer avant l’émission du PV.']
            : [];
    }

    private function cohortReasons(Collection $bulletins, Collection $decisions, Collection $inscrits): array
    {
        $bulletinIds = $bulletins->pluck('etudiant_id')->map(fn ($id) => (int) $id)->unique();
        $inscrits = $inscrits->map(fn ($id) => (int) $id)->unique();
        $cohortIds = $bulletinIds->merge($inscrits)->unique()->sort()->values();
        if ($cohortIds->isEmpty()) {
            return ['La cohorte du jury est vide.'];
        }

        $decisionIds = $decisions->pluck('etudiant_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();
        $reasons = $cohortIds->all() === $decisionIds->all() && $decisions->count() === $decisionIds->count()
            ? []
            : ['Chaque étudiant de la cohorte doit avoir exactement une décision.'];
        $sansBulletin = $inscrits->diff($bulletinIds)->count();
        if ($sansBulletin > 0) {
            $reasons[] = sprintf('%d inscrit(s) actif(s) sans bulletin du périmètre : générez les bulletins avant émission.', $sansBulletin);
        }
        $bulletinsParId = $bulletins->keyBy('id');

        if ($decisions->contains(fn ($decision) => ! $decision->decision
            || (int) $bulletinsParId->get($decision->bulletin_id)?->etudiant_id !== (int) $decision->etudiant_id)) {
            $reasons[] = 'Chaque décision doit être complète et liée à un bulletin du périmètre.';
        }

        return $reasons;
    }

    /**
     * La délibération dit-elle encore ce que disent les bulletins ?
     *
     * Une décision est GELÉE : sa moyenne et ses crédits sont recopiés au
     * moment du calcul, puis verrouillés à l'émission du PV — et jamais
     * déverrouillés. Le parcours réel d'une réclamation aboutie le montre : la
     * feuille est rouverte, la note passe de 08 à 14, le bulletin recalcule,
     * l'étudiant devient admis à 11,2 — et la décision reste « ajourné, 9,4 ».
     * Le PV rectificatif certifiait alors 9,4 pendant que le relevé réémis
     * affichait 11,2 : deux documents officiels signés, tous deux vérifiables
     * par code public, qui se contredisent sur le même étudiant.
     *
     * Le contrôle d'intégrité ne pouvait pas le voir : il vérifie l'empreinte
     * de l'instantané par elle-même, jamais sa concordance avec la source.
     *
     * On refuse donc l'émission plutôt que de sceller un écart. Le message dit
     * quoi faire — relancer le calcul des décisions — parce qu'un refus qui
     * n'indique pas la sortie est un mur.
     *
     * Les décisions que le jury a reprises à son compte (`override_par_jury`)
     * sont exclues : un humain les a motivées et signées, elles ne sont pas un
     * calcul à rejouer. Le jury reste souverain.
     */
    private function concordanceReasons(Collection $bulletins, Collection $decisions): array
    {
        $parEtudiant = $bulletins->groupBy('etudiant_id');
        $divergents = [];

        foreach ($decisions as $decision) {
            if ($decision->override_par_jury) {
                continue;
            }

            $periode = AgregatDeLaPeriode::parSemestre($parEtudiant->get($decision->etudiant_id, collect()));
            if ($periode === []) {
                // L'absence de bulletin est déjà dite par le contrôle de cohorte ;
                // la répéter ici noierait le message utile.
                continue;
            }

            $geleeMoyenne = $decision->moyenne_generale !== null ? (float) $decision->moyenne_generale : null;
            $divergence = ! AgregatDeLaPeriode::moyennesConcordent(
                $geleeMoyenne,
                AgregatDeLaPeriode::moyenne($periode),
            );

            if (AgregatDeLaPeriode::creditsDisponibles($periode)) {
                $divergence = $divergence
                    || (int) $decision->credits_obtenus !== AgregatDeLaPeriode::creditsObtenus($periode)
                    || (int) $decision->credits_attendus !== AgregatDeLaPeriode::creditsAttendus($periode);
            }
            // Pas de branche « les bulletins ne portent plus de crédits » : elle
            // serait morte. `esbtp_lmd_bulletins.credits_capitalises` et
            // `credits_totaux` sont NOT NULL avec valeur par défaut, donc
            // `creditsDisponibles()` ne peut pas rendre faux sur une période non
            // vide. Et si elle le pouvait, la décision porterait `0` (NOT NULL
            // elle aussi) face à `null` : divergence permanente, refus d'émission
            // sans issue, que relancer le calcul ne lèverait jamais.
            //
            // Distinguer « non calculé » de « zéro » demanderait de rendre ces
            // colonnes nullables — un vrai chantier, pas une branche.

            if ($divergence) {
                $divergents[] = (int) $decision->etudiant_id;
            }
        }

        if ($divergents === []) {
            return [];
        }

        $cites = array_slice($divergents, 0, 10);

        return [sprintf(
            'La délibération ne reflète plus les bulletins pour %d étudiant(s) (identifiants : %s%s). '
            .'Relancez le calcul des décisions avant d’émettre le procès-verbal.',
            count($divergents),
            implode(', ', $cites),
            count($divergents) > count($cites) ? ', …' : '',
        )];
    }

    /**
     * Une variation des notes ECUE peut laisser la moyenne et les crédits
     * identiques. Ne jamais sceller une trace approuvée devenue obsolète.
     * Aucun SQL ECUE pour les décisions historiques ou courantes.
     */
    private function annualGradeSheetReasons(Collection $sheets, array $semestres): array
    {
        $presentes = $sheets->pluck('semester')->map(fn ($s) => (string) $s)->unique();
        return collect($semestres)->map(fn ($s) => (string) $s)->diff($presentes)->isNotEmpty()
            ? ['Une feuille de notes validée est requise pour chaque semestre du jury annuel.'] : [];
    }

    private function annualEvidenceReasons(array $state): array
    {
        $annuel = $state['annuel'];
        $bulletins = $state['bulletins'];
        if ($bulletins->contains(fn ($b) => ! in_array((int) $b->semestre, $annuel['semestres'], true))) {
            return ['Le jury annuel contient un bulletin hors des semestres attendus.'];
        }
        $decisions = $state['decisions']->keyBy('etudiant_id');
        $references = [];
        foreach ($annuel['preuves'] as $semestre => $preuve) {
            $references[] = ['semestre' => $semestre, 'reference_id' => $preuve['reference']['id'],
                'approval_id' => $preuve['approval_id'], 'empreinte' => $preuve['empreinte']];
        }
        try {
            foreach (app(JuryDeliberationService::class)->proposerPourCohorteAnnuelle($state['jury'], $decisions->keys()->sort()->values(), $annuel, $bulletins) as $id => $calcul) {
                $decision = $decisions->get($id);
                $attendue = ApprovedAnnualJuryEvidence::pourPersistance($calcul, $references, $annuel['politique']);
                if ($attendue['academic_calculation_proof'] != $decision->academic_calculation_proof
                    || $decision->decision_auto !== $attendue['decision_auto'] || $decision->mention !== $attendue['mention']
                    || (int) $decision->bulletin_id !== (int) $attendue['bulletin_id']
                    || ! AgregatDeLaPeriode::moyennesConcordent((float) $decision->moyenne_generale, $attendue['moyenne'])
                    || $decision->moyenne_generale === null || (int) $decision->credits_obtenus !== $attendue['credits_obtenus']
                    || (int) $decision->credits_attendus !== $attendue['credits_attendus']
                    || (! $decision->override_par_jury && $decision->decision !== $decision->decision_auto)
                    || ($decision->override_par_jury && (mb_strlen(trim((string) $decision->motif_override)) < 5
                        || ! in_array($decision->vote_resultat, ESBTPLMDJuryDecision::VOTE_RESULTATS, true)))) {
                    return ['La preuve annuelle approuvée a changé pour le dossier '.$id.' : nouvelle revue obligatoire.'];
                }
            }
        } catch (\LogicException $e) {
            return ['La preuve annuelle approuvée ne concorde plus : '.$e->getMessage()];
        }
        return [];
    }

    private function approvedEvidenceReasons(Collection $bulletins, Collection $decisions, ?array $reference): array
    {
        $approuvees = $decisions->filter(fn ($d) => ($d->academic_calculation_proof['source'] ?? null) === 'approved_jury_policy');
        if ($approuvees->isEmpty()) {
            return [];
        }

        if ($reference === null) {
            return ['La référence approuvée du jury ne peut pas être vérifiée.'];
        }
        $politique = $reference['politique'];
        $parametres = $politique->parametres();
        $matieres = collect($reference['reference']['contenu']->subjects)
            ->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        try {
            $verificateurAgregats = LmdRetainedAggregateVerifier::depuisReference($reference['reference']['contenu']);
        } catch (\LogicException $e) {
            return [$e->getMessage()];
        }
        $sources = $bulletins->keyBy('id');
        $service = app(LMDBulletinService::class);
        $divergents = [];
        foreach ($approuvees->sortBy('bulletin_id')->chunk(100) as $lot) {
            $notes = ESBTPLMDResultatECUE::query()->whereIn('bulletin_id', $lot->pluck('bulletin_id')->unique())
                ->orderBy('id')->lockForUpdate()->get(['id', 'bulletin_id', 'matiere_id', 'moyenne', 'note_finale', 'note_rattrapage', 'note_session_normale'])
                ->groupBy('bulletin_id');
            $sourcesActuelles = LmdGenerationSourceFreshness::charger(
                $lot->map(fn ($d) => $sources->get($d->bulletin_id))->filter()->values(), $matieres, $service
            );
            foreach ($lot as $decision) {
                $preuve = $decision->academic_calculation_proof;
                $source = $sources->get($decision->bulletin_id);
                $gelee = $preuve['source_bulletins'][0] ?? [];
                $resultatsCourants = $notes->get($decision->bulletin_id, collect());
                $ecues = ApprovedJuryEvidence::ecues($resultatsCourants, $service);
                $minimum = collect(array_column($ecues, 'note'))->min();
                $agregatsConcordants = $verificateurAgregats === null
                    && ! isset($preuve['aggregate_verification']);
                if ($source && $verificateurAgregats !== null) {
                    try {
                        $agregatsConcordants = $verificateurAgregats->verifier($ecues, $source)
                            == ($preuve['aggregate_verification'] ?? null);
                    } catch (\LogicException) {
                        $agregatsConcordants = false;
                    }
                }
                $traceConcordante = false;
                if ($source) {
                    try {
                        $controle = LmdGenerationTraceCheck::verifier($source, $ecues, $verificateurAgregats, $sourcesActuelles[$source->id] ?? null, $resultatsCourants);
                        $generationVerifiee = LmdGenerationTraceCheck::referenceGenerationVerifiee($source, $controle,
                            $agregatsConcordants ? ($preuve['aggregate_verification'] ?? null) : null, $reference, count($matieres));
                        $traceConcordante = $controle == ($preuve['generation_trace_check'] ?? null)
                            && $generationVerifiee === ($preuve['bulletin_generation_verified'] ?? false);
                    } catch (\LogicException) {
                        // La trace est obsolète, ou ne correspond pas au bulletin.
                    }
                }
                $simulation = null;
                if ($source && $matieres !== [] && $matieres === array_column($ecues, 'matiere_id')
                    && ! collect(array_column($ecues, 'note'))->contains(fn ($note) => $note === null || ! is_finite($note) || $note < 0 || $note > 20)) {
                    try {
                        $simulation = $politique->simuler(
                            $source->moyenne_generale === null ? null : (float) $source->moyenne_generale,
                            $source->credits_capitalises, $source->credits_totaux, $minimum
                        );
                    } catch (\InvalidArgumentException) {
                        // La divergence sera exposée dans les motifs de préparation.
                    }
                }
                if (! $traceConcordante || ! $agregatsConcordants || $simulation === null || $simulation['decision_proposee'] === null
                    || $simulation['decision_proposee'] !== $decision->decision_auto
                    || $simulation['mention'] !== $decision->mention
                    || (! $decision->override_par_jury && $decision->decision !== $decision->decision_auto)
                    || ($decision->override_par_jury && trim((string) $decision->motif_override) === '')
                    || ! isset($preuve['validation_threshold'], $preuve['eliminatory_grade'], $preuve['minimum_ecue'])
                    || (float) $preuve['validation_threshold'] !== $parametres['validation']
                    || (float) $preuve['eliminatory_grade'] !== $parametres['eliminatoire']
                    || (float) $preuve['minimum_ecue'] !== (float) $minimum
                    || ($preuve['eliminatory_detected'] ?? null) !== ($parametres['eliminatoire'] > 0 && $minimum < $parametres['eliminatoire'])
                    || ! AgregatDeLaPeriode::moyennesConcordent(
                        $decision->moyenne_generale === null ? null : (float) $decision->moyenne_generale,
                        $source?->moyenne_generale === null ? null : (float) $source->moyenne_generale
                    )
                    || (int) $decision->credits_obtenus !== (int) $source?->credits_capitalises
                    || (int) $decision->credits_attendus !== (int) $source?->credits_totaux
                    || ! $source || (int) $source->etudiant_id !== (int) $decision->etudiant_id
                    || count($preuve['source_bulletins'] ?? []) !== 1
                    || (int) ($gelee['id'] ?? 0) !== (int) $source->id
                    || (int) ($gelee['classe_id'] ?? 0) !== (int) $source->classe_id
                    || (int) ($gelee['semestre'] ?? 0) !== (int) $source->semestre
                    || ! AgregatDeLaPeriode::moyennesConcordent(
                        isset($gelee['moyenne']) ? (float) $gelee['moyenne'] : null,
                        $source->moyenne_generale === null ? null : (float) $source->moyenne_generale
                    )
                    || (int) ($gelee['credits_obtenus'] ?? -1) !== (int) $source->credits_capitalises
                    || (int) ($gelee['credits_attendus'] ?? -1) !== (int) $source->credits_totaux
                    || (int) ($preuve['ecue_count'] ?? 0) !== count($ecues)
                    || ! is_string($preuve['ecue_digest'] ?? null)
                    || ! hash_equals($preuve['ecue_digest'], ApprovedJuryEvidence::empreinte($ecues))) {
                    $divergents[] = (int) $decision->etudiant_id;
                }
            }
        }

        return $divergents === [] ? [] : [sprintf(
            'La trace approuvée ne correspond plus aux bulletins ou ECUE de %d étudiant(s) (%s). Recalculez avec la même référence avant émission.',
            count($divergents), implode(', ', array_slice($divergents, 0, 10))
        )];
    }

    private function gradeSheetReasons(Collection $sheets): array
    {
        if ($sheets->isEmpty()) {
            return ['Aucune feuille de notes LMD ne couvre ce jury.'];
        }

        return $sheets->contains(fn ($sheet) => $sheet->status !== GradeSheetStatus::VALIDATED)
            ? ['Toutes les feuilles de notes du périmètre doivent être validées et verrouillées.']
            : [];
    }
}
