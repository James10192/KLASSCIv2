<?php

namespace App\Services;

use App\Models\ESBTPClasse;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPLMDBulletin;
use App\Models\ESBTPLMDDeliberation;
use App\Models\ESBTPLMDParcours;
use App\Models\ESBTPLMDResultatECUE;
use App\Models\ESBTPLMDResultatUE;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPNote;
use App\Models\ESBTPUniteEnseignement;
use App\Helpers\SettingsHelper;
use App\Services\LMD\CompositionDuBulletin;
use App\Services\LMD\Exceptions\MaquetteSansCompositionException;
use App\Services\LMD\LmdAcademicRuleProfile;
use App\Services\LMD\VocabulaireStructure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LMDBulletinService
{
    /**
     * Texte par defaut de la notice imprimee en bas du bulletin LMD.
     *
     * Volontairement neutre : il rappelle la regle UEMOA sans engager
     * l'etablissement a delivrer un document que l'application ne sait pas
     * produire. Une ecole qui delivre reellement une attestation ecrit sa
     * propre phrase dans le reglage « lmd_bulletin_notice_text »
     * (Configuration des bulletins > Textes du bulletin).
     */
    public const NOTICE_DEFAUT = "Un ECUE n'est ni transférable ni capitalisable. Les crédits d'une UE non acquise ne sont capitalisés qu'après validation de celle-ci.";

    /**
     * Les deux dependances portent un defaut, et ce n'est pas de la commodite :
     * les quatre tests unitaires du service l'instancient avec le seul profil de
     * regles (`new LMDBulletinService($profil)`). Un parametre exige ici leve un
     * `ArgumentCountError` dans ces quatre fichiers, sans qu'aucun ne soit
     * modifie. Les deux classes se construisent sans argument et ne lisent leurs
     * reglages qu'a l'appel, donc le defaut ne coute rien au conteneur, qui les
     * resout normalement en production.
     */
    public function __construct(
        private readonly LmdAcademicRuleProfile $rules,
        private readonly VocabulaireStructure $vocabulaire = new VocabulaireStructure,
        private readonly CompositionDuBulletin $composition = new CompositionDuBulletin,
        private readonly ?bool $rattrapageConserve = null,
    ) {}

    /** Cache des settings LMD pour eviter des requetes repetees. */
    protected array $settings = [];

    /** Trace partielle des valeurs réellement consommées, limitée à une génération. */
    private ?array $generationTrace = null;

    /** Une seule lecture par bulletin, jamais une requête par évaluation. */
    private ?bool $registreJury = null;
    private array $ajustementsJury = [];

    /** Pre-loaded notes grouped by matiere_id (avoid N+1). */
    protected ?\Illuminate\Support\Collection $preloadedNotes = null;

    /** Pre-loaded enseignant mapping matiere_id => enseignant_id (avoid N+1). */
    protected ?\Illuminate\Support\Collection $preloadedEnseignants = null;

    protected function getSetting(string $key, $default = null)
    {
        if (!isset($this->settings[$key])) {
            $this->settings[$key] = SettingsHelper::get($key, $default);
        }
        return $this->settings[$key];
    }

    private function libelleOuVocabulaire(string $cle, string $vocabulaire): string
    {
        $regle = trim((string) $this->getSetting($cle, ''));

        return $regle !== '' ? $regle : mb_strtoupper($vocabulaire, 'UTF-8');
    }

    protected function getValidationThreshold(): float
    {
        return $this->rules->validationThreshold();
    }

    /**
     * Get all possible periode label variants for a given semestre number.
     * Evaluations may store periode as '3', 'semestre3', 'S3', 'Semestre 3', etc.
     */
    public function getPeriodeVariants(int $semestre): array
    {
        return [
            (string) $semestre,
            'semestre' . $semestre,
            'S' . $semestre,
            'Semestre ' . $semestre,
            'semestre ' . $semestre,
        ];
    }

    /**
     * Generer le bulletin LMD complet pour un etudiant.
     *
     * @param int $etudiantId
     * @param int $classeId
     * @param int $anneeUniversitaireId
     * @param int $semestre (1-10)
     * @return ESBTPLMDBulletin
     */
    public function genererBulletinLMD(
        int $etudiantId,
        int $classeId,
        int $anneeUniversitaireId,
        int $semestre,
        bool $skipRanksAndStats = false
    ): ESBTPLMDBulletin {
        $this->generationTrace = ['unites' => [], 'acquisition' => null, 'evaluations' => [], 'rattrapages' => []];
        try {
            return DB::transaction(function () use ($etudiantId, $classeId, $anneeUniversitaireId, $semestre, $skipRanksAndStats) {

                $existant = ESBTPLMDBulletin::query()
                    ->where('etudiant_id', $etudiantId)
                    ->where('classe_id', $classeId)
                    ->where('annee_universitaire_id', $anneeUniversitaireId)
                    ->where('semestre', $semestre)
                    ->lockForUpdate()
                    ->first();
                if ($existant && $existant->is_published) {
                    throw new \RuntimeException('Ce bulletin LMD est publié : régénération interdite.');
                }

                $classe = ESBTPClasse::with(['parcours.mention.domaine', 'parcours.filiere', 'niveau'])->findOrFail($classeId);

                // 0. La composition du semestre, lue AVANT la moindre écriture.
                // Un bulletin qu'on va refuser de recalculer ne doit pas non plus
                // voir son en-tête réécrit ni son horodatage bougé : ce sont
                // justement les deux signaux qui feraient croire qu'il a été traité.
                $ues = $this->getUEsForSemestre($classe, $semestre);
                $this->refuserSurUneMaquetteVide($etudiantId, $classeId, $anneeUniversitaireId, $semestre, $ues);

                // 1. Creer ou mettre a jour le bulletin
                $bulletin = $this->poserEnTeteDuBulletin($classe, $etudiantId, $classeId, $anneeUniversitaireId, $semestre);

                $this->prechargerNotesEtEnseignants($etudiantId, $classeId, $semestre, $anneeUniversitaireId);

                $this->registreJury ??= \Illuminate\Support\Facades\Schema::hasTable('lmd_harmonisations');
                if ($this->registreJury) {
                    $this->ajustementsJury = DB::table('lmd_harmonisations')
                        ->where('annee_universitaire_id', $anneeUniversitaireId)->where('classe_id', $classeId)
                        ->where('etudiant_id', $etudiantId)->where('semestre', $semestre)->where('statut', 'valide')
                        ->orderBy('id')->get(['id', 'matiere_id', 'composante', 'evaluation_id', 'points', 'regles', 'resultat'])
                        ->groupBy('matiere_id')->all();
                }

                // 3. Calculer les resultats par UE et ECUE
                $resultatsUEs = [];
                $creditsTotaux = 0;

                foreach ($ues as $ue) {
                    $resultatUE = $this->calculerResultatUE($bulletin, $ue, $etudiantId, $classeId, $semestre, $anneeUniversitaireId, $classe->parcours_id ? (int) $classe->parcours_id : null);
                    $resultatsUEs[] = $resultatUE;
                    $creditsTotaux += $ue->creditEffectif();
                }

                if ($this->ajustementsJury !== []) {
                    throw new \LogicException('Une matière harmonisée ne correspond plus à la maquette ou aux notes sources.');
                }
                $this->composition->elaguerLesUnites($bulletin, $resultatsUEs);

                // 4. Calculer la moyenne generale ponderee par credits
                $moyenneGenerale = $this->calculerMoyenneGenerale($resultatsUEs);

                // 5. Appliquer la compensation inter-UE
                $creditsCapitalises = $this->appliquerCompensation($resultatsUEs, $moyenneGenerale);

                // Trace de génération, pas une certification de référence ni des notes brutes.
                // Ecrite avec les agrégats, dans la transaction existante.
                $bulletin->forceFill(['generation_proof' => [
                    'schema' => 2,
                    'source' => 'generation_lmd_agregats_effectifs',
                    'generated_at' => now()->toIso8601String(),
                    'bulletin_id' => (int) $bulletin->id,
                    'etudiant_id' => $etudiantId,
                    'classe_id' => $classeId,
                    'annee_universitaire_id' => $anneeUniversitaireId,
                    'semestre' => $semestre,
                    'unites' => array_values($this->generationTrace['unites']),
                    'acquisition' => $this->generationTrace['acquisition'],
                    'moyenne' => $moyenneGenerale,
                    'credits_obtenus' => $creditsCapitalises,
                    'credits_attendus' => $creditsTotaux,
                    'reference_verified' => false,
                ]]);

                // 6. Mettre a jour le bulletin
                $bulletin->update([
                    'moyenne_generale' => $moyenneGenerale,
                    'credits_capitalises' => $creditsCapitalises,
                    'credits_totaux' => $creditsTotaux,
                    'updated_by' => auth()->id(),
                ]);

                // 7. Calculer les rangs et stats (skip si batch — sera fait une seule fois apres la boucle)
                if (!($skipRanksAndStats ?? false)) {
                    $this->calculerRangsClasse($classeId, $anneeUniversitaireId, $semestre);
                    $this->calculerStatsPromo($classeId, $anneeUniversitaireId, $semestre);
                }

                return $bulletin->fresh([
                    'resultatsUEs.uniteEnseignement',
                    'resultatsUEs.resultatsECUEs.matiere',
                    'etudiant',
                    'classe',
                    'deliberation',
                ]);
            });
        } finally {
            $this->generationTrace = null;
            $this->ajustementsJury = [];
        }
    }

    /**
     * Génération opt-in des agrégats sous une référence approuvée.
     * Le moteur utilise les règles numériques conservées ; la composition
     * opérationnelle doit encore concorder avec la maquette conservée.
     * Aucun changement des réglages du tenant ni certification rétroactive.
     * Les mentions, rangs, textes et présentation ne sont pas certifiés ici.
     */
    public function genererSousReferenceApprouvee(
        int $etudiantId, int $classeId, int $anneeId, int $semestre,
        int $referenceId, int $approvalId, string $empreinte
    ): ESBTPLMDBulletin {
        abort_unless(auth()->user()?->can('lmd.bulletins.generate'), 403);

        return DB::transaction(function () use ($etudiantId, $classeId, $anneeId, $semestre, $referenceId, $approvalId, $empreinte): ESBTPLMDBulletin {
            $preuve = app(\App\Domain\AcademicPilotage\Services\AcademicReferenceApprovals::class)
                ->politiquePourCalcul($referenceId, $approvalId, $empreinte, $classeId, $anneeId, 'semestre'.$semestre, 'acquisition_lmd');
            $contenu = $preuve['reference']['contenu'];
            $verificateur = \App\Services\LMD\LmdRetainedAggregateVerifier::depuisReference($contenu);
            $regles = (array) $contenu->regles_observees;
            $poids = $regles['ponderation'] ?? null;
            if ($verificateur === null || ! array_key_exists('ponderation', $regles)
                || ! is_bool($regles['rattrapage_replace'] ?? null)
                || ($poids !== null && (! is_numeric($poids->cc ?? null) || ! is_numeric($poids->examen ?? null)
                    || ! is_finite((float) $poids->cc) || ! is_finite((float) $poids->examen)
                    || $poids->cc < 0 || $poids->examen < 0))) {
                throw new \LogicException('Référence LMD incomplète pour la génération des agrégats.');
            }

            $acquisition = $preuve['politique']->parametres();
            $valeurs = [
                'lmd_validation_threshold' => $acquisition['validation'],
                'lmd_compensation_inter_ue' => $acquisition['compensation_inter_ue'],
                'lmd_compensation_inter_ue_minimum' => $acquisition['minimum_inter_ue'],
                'lmd_ponderation_cc_examen' => $poids !== null,
                'lmd_cc_weight' => $poids->cc ?? 0,
                'lmd_exam_weight' => $poids->examen ?? 0,
            ];
            $profil = new LmdAcademicRuleProfile(static fn (string $key, mixed $default = null): mixed => $valeurs[$key] ?? $default);
            // Instance isolée : aucune modification du profil ou du cache du
            // service courant, même si la transaction échoue.
            $moteur = new self($profil, $this->vocabulaire, $this->composition, $regles['rattrapage_replace']);
            $bulletin = $moteur->genererBulletinLMD($etudiantId, $classeId, $anneeId, $semestre, true);
            $resultats = ESBTPLMDResultatECUE::query()->where('bulletin_id', $bulletin->id)
                ->orderBy('id')->lockForUpdate()->get(['id', 'bulletin_id', 'matiere_id', 'moyenne', 'note_finale', 'note_rattrapage', 'note_session_normale']);
            $ecues = \App\Services\LMD\ApprovedJuryEvidence::ecues($resultats, $moteur);
            $matieres = collect($contenu->subjects)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $sources = \App\Services\LMD\LmdGenerationSourceFreshness::charger(collect([$bulletin]), $matieres, $moteur);
            $agregats = $verificateur->verifier($ecues, $bulletin);
            $controle = \App\Services\LMD\LmdGenerationTraceCheck::verifier($bulletin, $ecues, $verificateur, $sources[$bulletin->id] ?? null, $resultats);
            if (! \App\Services\LMD\LmdGenerationTraceCheck::concordanceComplete($controle, count($matieres))) {
                throw new \LogicException('Génération LMD : les sources ou paramètres ne concordent pas intégralement avec la référence.');
            }
            $trace = $bulletin->generation_proof;
            $trace['reference_verified'] = true;
            $trace['reference_generation'] = [
                'scope' => 'effective_grades_and_credits',
                'reference_id' => $referenceId, 'approval_id' => $approvalId, 'empreinte' => $empreinte,
                'aggregate_verification' => $agregats,
            ];
            $bulletin->forceFill(['generation_proof' => $trace])->save();

            return $bulletin;
        });
    }

    public function studentIdsForGenerationCohort(int $classeId, int $anneeUniversitaireId): Collection
    {
        return $this->requeteCohortesGeneration($anneeUniversitaireId)
            ->where('classe_id', $classeId)
            ->orderBy('etudiant_id')
            ->pluck('etudiant_id')
            ->map(fn ($id): int => (int) $id);
    }

    /** Vérifie un seul dossier, sans charger toute la cohorte. */
    public function verifierInscritSousVerrou(int $etudiantId, int $classeId, int $anneeId): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Vérification de cohorte hors transaction.');
        }
        $inscription = $this->requeteCohortesGeneration($anneeId)->where('classe_id', $classeId)
            ->where('etudiant_id', $etudiantId)->orderBy('id')->lockForUpdate()->first(['id']);
        if (! $inscription) {
            throw new \LogicException('Inscription active introuvable pour la génération sous référence.');
        }
    }

    /** Même périmètre que la génération, pour un lot borné de classes. */
    public function studentIdsForGenerationCohorts(array $classeIds, int $anneeUniversitaireId): Collection
    {
        if ($classeIds === []) {
            return collect();
        }

        return $this->requeteCohortesGeneration($anneeUniversitaireId)
            ->whereIn('classe_id', $classeIds)
            ->orderBy('classe_id')->orderBy('etudiant_id')
            ->get(['classe_id', 'etudiant_id'])
            ->groupBy('classe_id')
            ->map(fn (Collection $lignes) => $lignes->pluck('etudiant_id')->map(fn ($id): int => (int) $id));
    }

    private function requeteCohortesGeneration(int $anneeUniversitaireId): \Illuminate\Database\Query\Builder
    {
        // Requête brute : appliquer explicitement les deux soft-deletes.
        return DB::table('esbtp_inscriptions')
            ->where('annee_universitaire_id', $anneeUniversitaireId)
            ->where('status', 'active')
            ->where('workflow_step', 'etudiant_cree')
            ->whereNull('esbtp_inscriptions.deleted_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('esbtp_etudiants')
                ->whereColumn('esbtp_etudiants.id', 'esbtp_inscriptions.etudiant_id')
                ->whereNull('esbtp_etudiants.deleted_at'));
    }

    /**
     * Generer les bulletins pour toute une classe.
     */
    public function genererBulletinsClasse(int $classeId, int $anneeUniversitaireId, int $semestre): array
    {
        ESBTPClasse::findOrFail($classeId);

        $bulletins = [];
        $errors = [];
        foreach ($this->studentIdsForGenerationCohort($classeId, $anneeUniversitaireId) as $studentId) {
            try {
                $bulletins[] = $this->genererBulletinLMD(
                    $studentId,
                    $classeId,
                    $anneeUniversitaireId,
                    $semestre,
                    skipRanksAndStats: true // Calculer une seule fois apres la boucle
                );
            } catch (MaquetteSansCompositionException $e) {
                // Sans ce rattrapage, le `catch (\Exception)` juste en dessous
                // l'avalerait : la maquette vide vaut pour TOUTE la classe, donc
                // l'écran afficherait « 0/25 bulletins générés » sans jamais dire
                // pourquoi. On laisse remonter, le contrôleur le dit une fois.
                throw $e;
            } catch (\Exception $e) {
                Log::error("LMD Bulletin generation failed for etudiant {$studentId}: {$e->getMessage()}");
                $errors[] = $studentId;
            }
        }

        // Calculer rangs et stats une seule fois pour toute la classe
        if (count($bulletins) > 0) {
            $this->calculerRangsClasse($classeId, $anneeUniversitaireId, $semestre);
            $this->calculerStatsPromo($classeId, $anneeUniversitaireId, $semestre);
        }

        return $bulletins;
    }

    /**
     * Le bulletin et son en-tête : rangs de la structure, libellé du parcours.
     *
     * Le libellé se compose automatiquement à partir du niveau et de la filière
     * (« LICENCE 3 GCV BATIMENT & URBANISME ») quand le réglage
     * `lmd_bulletin_parcours_auto` est posé ; sinon on imprime le nom du
     * parcours tel que l'école l'a saisi.
     */
    private function poserEnTeteDuBulletin(
        ESBTPClasse $classe,
        int $etudiantId,
        int $classeId,
        int $anneeUniversitaireId,
        int $semestre
    ): ESBTPLMDBulletin {
        $parcours = $classe->parcours;
        $parcoursAuto = $this->getSetting('lmd_bulletin_parcours_auto', '1') == '1';
        $parcoursLabel = $parcours
            ? ($parcoursAuto
                ? $parcours->genererLabelBulletin($classe->niveau)
                : (string) $parcours->name)
            : ($classe->niveau?->name ?? '');

        return ESBTPLMDBulletin::updateOrCreate(
            [
                'etudiant_id' => $etudiantId,
                'classe_id' => $classeId,
                'annee_universitaire_id' => $anneeUniversitaireId,
                'semestre' => $semestre,
            ],
            [
                'parcours_id' => $parcours?->id,
                'niveau' => $classe->niveau?->name,
                'domaine_label' => $parcours?->mention?->domaine?->name,
                'mention_label' => $parcours?->mention?->name,
                'parcours_label' => $parcoursLabel,
                'updated_by' => auth()->id(),
            ]
        );
    }

    /**
     * Les notes et les enseignants du semestre, chargés une fois pour toutes.
     *
     * Sans ce préchargement, chaque élément constitutif irait chercher ses notes
     * et son enseignant tout seul : une requête par élément et par étudiant.
     */
    private function prechargerNotesEtEnseignants(
        int $etudiantId,
        int $classeId,
        int $semestre,
        int $anneeUniversitaireId
    ): void {
        $this->preloadedNotes = $this->notesDuSemestreParEcue($etudiantId, $classeId, $semestre, $anneeUniversitaireId);

        $this->preloadedEnseignants = ESBTPEvaluation::where('classe_id', $classeId)
            ->where('annee_universitaire_id', $anneeUniversitaireId)
            ->whereNotNull('enseignant_id')
            ->distinct()
            ->pluck('enseignant_id', 'matiere_id');
    }

    /**
     * Lecture commune au bulletin et au diagnostic : les notes d'un seul
     * étudiant, en une lecture groupée, selon les mêmes périodes et statuts.
     * Aucun bulletin n'est créé ni modifié.
     */
    public function notesDuSemestreParEcue(int $etudiantId, int $classeId, int $semestre, int $anneeUniversitaireId): Collection
    {
        $periodeVariants = $this->getPeriodeVariants($semestre);

        return ESBTPNote::where('etudiant_id', $etudiantId)
            ->where('classe_id', $classeId)
            ->whereHas('evaluation', function ($q) use ($periodeVariants, $anneeUniversitaireId) {
                $q->whereIn('periode', $periodeVariants)
                    ->where('annee_universitaire_id', $anneeUniversitaireId)
                    ->where('status', ESBTPEvaluation::STATUS_COMPLETED);
            })
            ->with('evaluation')
            ->get()
            ->groupBy('matiere_id');
    }

    /**
     * Une maquette vide ne recalcule pas un bulletin qui porte déjà des lignes.
     *
     * Le pivot de maquette ne rend momentanément rien dans des cas parfaitement
     * ordinaires : le nettoyage avant réimport supprime les liens parcours-unité
     * PUIS met les unités à la corbeille, et désactiver les matières d'une unité
     * vide sa composition. Recalculer dans cette fenêtre écrirait une moyenne
     * nulle et des crédits à zéro sous une liste d'unités intacte, et sortirait
     * l'étudiant du classement — décalant les rangs de toute sa classe.
     *
     * On refuse, et on refuse BRUYAMMENT. La condition vaut pour la classe
     * entière : rendre le bulletin tel quel ferait annoncer « 25 bulletins
     * générés » à une génération en masse qui n'en a recalculé aucun. Une donnée
     * fausse remplacée par un message faux n'est pas un progrès.
     *
     * La PREMIÈRE génération, elle, passe : il n'y a encore rien à protéger, et
     * une école qui prépare sa maquette garde le comportement d'avant.
     */
    private function refuserSurUneMaquetteVide(
        int $etudiantId,
        int $classeId,
        int $anneeUniversitaireId,
        int $semestre,
        Collection $ues
    ): void {
        if ($ues->isNotEmpty()) {
            return;
        }

        $bulletin = ESBTPLMDBulletin::query()
            ->where('etudiant_id', $etudiantId)
            ->where('classe_id', $classeId)
            ->where('annee_universitaire_id', $anneeUniversitaireId)
            ->where('semestre', $semestre)
            ->first();

        if ($bulletin === null) {
            return;
        }

        $lignes = ESBTPLMDResultatUE::query()->where('bulletin_id', $bulletin->id)->count();

        if ($lignes === 0) {
            return;
        }

        Log::warning('Maquette sans composition : recalcul du bulletin refusé', [
            'bulletin_id' => $bulletin->id,
            'classe_id' => $classeId,
            'semestre' => $semestre,
            'lignes_conservees' => $lignes,
        ]);

        throw new MaquetteSansCompositionException($semestre);
    }

    /**
     * Recuperer les UEs pour un semestre donne.
     */
    public function getUEsForSemestre(ESBTPClasse $classe, int $semestre): \Illuminate\Support\Collection
    {
        // On charge le pivot ENTIER, sans filtrer par maquette.
        //
        // Contraindre ici semblait economique, mais c'etait le contraire d'un
        // gain : le repli sur la cle etrangere de getEcuesEffectifs() ne peut
        // reconnaitre un element deja porte par le pivot que s'il le VOIT. Filtre
        // en SQL, l'element reserve a un autre parcours disparaissait de la
        // collection, le repli le prenait pour un element sans pivot, et le
        // reintroduisait — dans la maquette d'a cote, et sans son pivot, donc
        // avec les valeurs de la matiere au lieu de celles de la maquette.
        //
        // La maquette se tranche a un seul endroit, en memoire, dans
        // getEcuesEffectifs(). Le cout reste celui d'un chargement anticipe par
        // requete : les seize mille requetes redoutees viendraient d'une requete
        // PAR UNITE ET PAR ETUDIANT, que personne ne fait ici.
        $eagerLoad = [
            'ecues' => fn($q) => $q->where('esbtp_matieres.is_active', true)->orderBy('esbtp_ue_matiere.ordre_bulletin')->orderBy('esbtp_matieres.code'),
            'matieres' => fn($q) => $q->where('is_active', true)->orderBy('ordre_bulletin')->orderBy('code'),
        ];

        if ($classe->parcours_id) {
            $pivotData = DB::table('esbtp_lmd_parcours_ue')
                ->where('parcours_id', $classe->parcours_id)
                ->where('semestre', $semestre)
                ->orderBy('ordre')
                ->get();

            if ($pivotData->isNotEmpty()) {
                $ueIds = $pivotData->pluck('unite_enseignement_id');
                $ues = ESBTPUniteEnseignement::active()
                    ->with($eagerLoad)
                    ->whereIn('id', $ueIds)
                    ->get()
                    ->keyBy('id');

                return $pivotData->map(function ($p) use ($ues) {
                    $ue = $ues->get($p->unite_enseignement_id);
                    if ($ue === null) {
                        return null;
                    }

                    // Le crédit de CETTE maquette, quand elle en grave un.
                    //
                    // Sans cette ligne, le bulletin d'un parcours calculait son
                    // total avec le crédit de la FICHE — c'est-à-dire celui du
                    // premier parcours qui a importé l'unité. Sur esbtp-abidjan,
                    // Bâtiment et Travaux Publics partagent des unités à crédits
                    // divergents : le second parcours comparait ses crédits
                    // obtenus à un dénominateur emprunté au premier, et la
                    // frontière entre « admis » et « admis sous condition » se
                    // déplaçait, sans qu'aucune erreur ne soit levée.
                    //
                    // `!== null` et non `?:` ni `??` sur la valeur brute : un
                    // crédit de 0 est une décision de l'école (unité qui ne
                    // rapporte rien dans ce parcours), pas une absence.
                    $ue->creditDeLaMaquette = $p->credit !== null ? (int) $p->credit : null;

                    return $ue;
                })->filter()->values();
            }
        }

        // Repli : classe sans parcours. Le pivot parcours -> UE, qui porte
        // l'ordre du cas nominal, n'existe pas ici. On respecte l'ordre pose
        // sur l'UE elle-meme quand il y en a un, et on retombe sur le code
        // sinon — donc a l'identique tant qu'aucun ordre n'est renseigne.
        return ESBTPUniteEnseignement::active()
            ->with($eagerLoad)
            ->where('semestre', $semestre)
            ->where('filiere_id', $classe->filiere_id)
            ->where('niveau_id', $classe->niveau_etude_id)
            ->orderByRaw('ordre IS NULL, ordre')
            ->orderBy('code')
            ->get();
    }

    /**
     * Calculer le resultat d'une UE pour un etudiant.
     */
    protected function calculerResultatUE(
        ESBTPLMDBulletin $bulletin,
        ESBTPUniteEnseignement $ue,
        int $etudiantId,
        int $classeId,
        int $semestre,
        int $anneeUniversitaireId,
        ?int $parcoursId = null
    ): ESBTPLMDResultatUE {

        // Creer/mettre a jour le resultat UE
        $resultatUE = $this->composition->reprendreOuCreer(
            ESBTPLMDResultatUE::query(),
            [
                'bulletin_id' => $bulletin->id,
                'unite_enseignement_id' => $ue->id,
            ],
            [
                'etudiant_id' => $etudiantId,
                // Le crédit de la maquette lue, pas celui de la fiche : c'est ce
                // résultat qui pondère ensuite la moyenne générale et qui sert de
                // dénominateur aux crédits capitalisés.
                'credit' => $ue->creditEffectif(),
                'updated_by' => auth()->id(),
            ]
        );

        if ($this->generationTrace !== null) {
            $this->generationTrace['unites'][$ue->id] = [
                'ue_id' => (int) $ue->id, 'credit' => (int) $resultatUE->credit,
                'ecues' => [], 'moyenne' => null, 'historique_conserve' => false,
            ];
        }

        // Calculer les resultats de chaque ECUE — pivot prioritaire, fallback HasMany.
        // Le parcours decide de la composition : sans lui, un element propre a une
        // autre maquette entrerait dans cette moyenne, et un element surcharge y
        // entrerait DEUX fois, avec son coefficient compte deux fois.
        [$resultatsECUEs, $totalPoints, $totalCoefficients] = $this->calculerLesElementsDeLUnite(
            $bulletin, $resultatUE, $ue, $etudiantId, $classeId, $semestre, $anneeUniversitaireId, $parcoursId
        );

        // La maquette ne rattache plus aucun élément à cette unité alors qu'elle
        // en portait : sa moyenne, son statut et sa mention sont laissés intacts.
        // (Son crédit, lui, vient d'être réécrit avec celui de la maquette — c'est
        // voulu : il ne dépend pas des notes.) Écrire ici une moyenne vide et un
        // « non acquis » retirerait ses crédits du capitalisé alors que le total
        // continue de les compter — et ferait bouger la moyenne générale du
        // bulletin, donc la frontière entre admis et admis sous condition.
        if ($this->composition->elaguerLesElements($resultatUE, $resultatsECUEs)) {
            if ($this->generationTrace !== null) {
                $this->generationTrace['unites'][$ue->id]['historique_conserve'] = true;
                $this->generationTrace['unites'][$ue->id]['moyenne'] = $resultatUE->moyenne === null ? null : (float) $resultatUE->moyenne;
            }
            return $resultatUE;
        }

        // Moyenne UE = Σ(moyenne_ecue × coeff_ecue) / Σ coeff_ecue
        $moyenneUE = $totalCoefficients > 0
            ? round($totalPoints / $totalCoefficients, 2)
            : null;

        if ($this->generationTrace !== null) {
            $this->generationTrace['unites'][$ue->id]['moyenne'] = $moyenneUE;
        }

        // Statut initial (AQ si >= seuil, NAQ sinon — APC sera applique apres)
        $threshold = $this->getValidationThreshold();
        $statut = ESBTPLMDResultatUE::STATUT_NAQ;
        if ($moyenneUE !== null && $moyenneUE >= $threshold) {
            $statut = ESBTPLMDResultatUE::STATUT_AQ;
        }

        $resultatUE->update([
            'moyenne' => $moyenneUE,
            'statut' => $statut,
            'mention' => $this->determinerMentionUE($moyenneUE),
            'updated_by' => auth()->id(),
        ]);

        return $resultatUE;
    }

    /**
     * Les elements constitutifs d'une unite, et les deux sommes qui font sa moyenne.
     *
     * @return array{0: array<int, ESBTPLMDResultatECUE>, 1: float, 2: float}
     *         les resultats calcules, la somme des points ponderes, la somme des coefficients
     */
    private function calculerLesElementsDeLUnite(
        ESBTPLMDBulletin $bulletin,
        ESBTPLMDResultatUE $resultatUE,
        ESBTPUniteEnseignement $ue,
        int $etudiantId,
        int $classeId,
        int $semestre,
        int $anneeUniversitaireId,
        ?int $parcoursId
    ): array {
        // Le parcours decide de la composition : sans lui, un element propre a une
        // autre maquette entrerait dans cette moyenne, et un element surcharge y
        // entrerait DEUX fois, avec son coefficient compte deux fois.
        $ecues = $ue->getEcuesEffectifs($parcoursId);
        $resultats = [];
        $totalPoints = 0.0;
        $totalCoefficients = 0.0;

        foreach ($ecues as $ecue) {
            $resultatECUE = $this->calculerResultatECUE(
                $bulletin, $resultatUE, $ecue, $etudiantId, $classeId, $semestre, $anneeUniversitaireId
            );
            $resultats[] = $resultatECUE;

            $noteEffective = $this->noteEffectiveECUE($resultatECUE);

            // Priorité: pivot coefficient > matière coefficient_ecue > matière coefficient > 1
            $coeff = $ecue->pivot?->coefficient_ecue ?? $ecue->coefficient_ecue ?? $ecue->coefficient ?? 1;
            if ($this->generationTrace !== null) {
                $this->generationTrace['unites'][$ue->id]['ecues'][] = [
                    'matiere_id' => (int) $ecue->id, 'coefficient' => (float) $coeff,
                    'note_effective' => $noteEffective,
                    'session_normale' => $this->generationTrace['evaluations'][$ecue->id] ?? null,
                    'rattrapage' => $this->generationTrace['rattrapages'][$ecue->id] ?? null,
                ];
                unset($this->generationTrace['evaluations'][$ecue->id], $this->generationTrace['rattrapages'][$ecue->id]);
            }
            if ($noteEffective !== null) {
                $totalPoints += $noteEffective * (float) $coeff;
                $totalCoefficients += (float) $coeff;
            }
        }

        return [$resultats, $totalPoints, $totalCoefficients];
    }

    /**
     * Calculer le resultat d'un ECUE (matiere) pour un etudiant.
     */
    protected function calculerResultatECUE(
        ESBTPLMDBulletin $bulletin,
        ESBTPLMDResultatUE $resultatUE,
        ESBTPMatiere $ecue,
        int $etudiantId,
        int $classeId,
        int $semestre,
        int $anneeUniversitaireId
    ): ESBTPLMDResultatECUE {

        // Calculer la moyenne ECUE depuis les notes (use preloaded data if available)
        $moyenneECUE = $this->calculerMoyenneECUE(
            $etudiantId, $ecue->id, $classeId, $semestre, $anneeUniversitaireId,
            $this->preloadedNotes?->get($ecue->id, collect())
        );

        if (isset($this->ajustementsJury[$ecue->id])) {
            $session = &$this->generationTrace['evaluations'][$ecue->id];
            $titres = $this->preloadedNotes->get($ecue->id, collect())->pluck('evaluation.titre', 'evaluation_id')->all();
            $source = \App\Services\LMD\HarmonisationCalcul::empreinteSources($session);
            foreach ($this->ajustementsJury[$ecue->id] as $ligne) {
                $simulation = json_decode($ligne->resultat, true, 512, JSON_THROW_ON_ERROR);
                if (($simulation['source'] ?? null) !== $source) {
                    throw new \LogicException('Les notes sources ont changé depuis la validation du jury. Une nouvelle revue est nécessaire.');
                }
                \App\Services\LMD\HarmonisationCalcul::ajouter($session, (array) $ligne,
                    json_decode($ligne->regles, true, 512, JSON_THROW_ON_ERROR), $titres);
                $session['harmonisations'][array_key_last($session['harmonisations'])]['id'] = (int) $ligne->id;
            }
            $moyenneECUE = \App\Services\LMD\LmdGenerationEvaluationReplay::session($session);
            unset($this->ajustementsJury[$ecue->id]);
        }

        // Trouver l'enseignant principal (use preloaded map if available)
        $enseignantId = $this->getEnseignantForECUE($ecue->id, $classeId, $anneeUniversitaireId, $this->preloadedEnseignants);

        $attributs = [
            'resultat_ue_id' => $resultatUE->id,
            'etudiant_id' => $etudiantId,
            'moyenne' => $moyenneECUE,
            'credit' => $ecue->pivot?->credit_ecue ?? $ecue->credit_ecue ?? 0,
            'enseignant_id' => $enseignantId,
            'updated_by' => auth()->id(),
        ];

        // `withTrashed()` : un élément retiré puis remis à la maquette doit
        // retrouver sa note de seconde session, pas repartir de zéro.
        $existant = ESBTPLMDResultatECUE::withTrashed()
            ->where('bulletin_id', $bulletin->id)
            ->where('matiere_id', $ecue->id)
            ->first();

        // Une seconde session a eu lieu : « note_finale » doit être rejouée sur la
        // moyenne de premiere session COURANTE. Sans cela, elle reste figee sur la
        // valeur calculee le jour du rattrapage : corriger apres coup une note de
        // premiere session (un 8 rectifie en 15) ne servirait plus a rien, la
        // regeneration du bulletin continuerait de retenir l'ancien max, et
        // l'etudiant perdrait des points sans message ni trace.
        if ($existant && $existant->note_rattrapage !== null) {
            $attributs['note_session_normale'] = $moyenneECUE;
            $remplacer = $this->rattrapageConserve ?? (bool) $this->getSetting('lmd_rattrapage_replace', false);
            $attributs['note_finale'] = $this->noteFinaleApresRattrapage(
                $moyenneECUE === null ? null : (float) $moyenneECUE,
                (float) $existant->note_rattrapage,
                $remplacer
            );
            if ($this->generationTrace !== null) {
                $this->generationTrace['rattrapages'][$ecue->id] = [
                    'note' => (float) $existant->note_rattrapage,
                    'remplacement' => $remplacer,
                    'note_finale' => $attributs['note_finale'],
                ];
            }
        }

        return $this->composition->reprendreOuCreer(
            ESBTPLMDResultatECUE::query(),
            [
                'bulletin_id' => $bulletin->id,
                'matiere_id' => $ecue->id,
            ],
            $attributs
        );
    }

    /**
     * Note retenue apres seconde session, selon le reglage d'instance
     * `lmd_rattrapage_replace` : la meilleure des deux notes (defaut), ou celle
     * du rattrapage. Source unique de la regle, partagee avec la planification
     * des sessions de rattrapage.
     *
     * Un zero est une note : seul `null` signifie « pas de note ».
     */
    public function noteFinaleApresRattrapage(?float $noteSessionNormale, ?float $noteRattrapage, ?bool $remplacer = null): ?float
    {
        if ($noteRattrapage === null) {
            return null;
        }

        if ($remplacer ?? (bool) $this->getSetting('lmd_rattrapage_replace', false)) {
            return $noteRattrapage;
        }

        return $noteSessionNormale === null
            ? $noteRattrapage
            : max($noteSessionNormale, $noteRattrapage);
    }

    /**
     * Note retenue pour un ECUE dans les agregats du bulletin.
     *
     * Quand une seconde session a eu lieu, « note_finale » porte le resultat que l'ecole
     * a decide de retenir (la meilleure des deux notes, ou celle du rattrapage, selon le
     * reglage « lmd_rattrapage_replace »). Elle prime alors sur la moyenne de premiere
     * session : c'est par ce seul point que le rattrapage se propage a la moyenne de
     * l'unite, a son statut acquis/non acquis, aux credits capitalises, a la moyenne
     * generale, au rang, au releve et a la deliberation.
     *
     * Seul « null » signifie « pas de seconde session ». Une note finale de zero est une
     * note comme une autre et doit remplacer la moyenne de premiere session : on ne teste
     * donc jamais cette valeur par sa verite.
     */
    public function noteEffectiveECUE(object $resultatECUE): ?float
    {
        $noteFinale = $resultatECUE->note_finale ?? null;

        if ($noteFinale !== null) {
            return (float) $noteFinale;
        }

        $moyenne = $resultatECUE->moyenne ?? null;

        return $moyenne === null ? null : (float) $moyenne;
    }

    /**
     * Calculer la moyenne d'un ECUE depuis les notes des evaluations.
     *
     * Moyenne ECUE = Σ(note_normalized × coeff_eval) / Σ coeff_eval
     *
     * Si l'ecole applique la ponderation (LmdAcademicRuleProfile::ponderationAppliquee),
     * cette moyenne se fait a part pour les examens et pour le reste (controle
     * continu), puis les deux se ponderent : 40/60 par defaut. Une seule des deux
     * parties presente compte seule. Une absence vaut 0, comme sans ponderation.
     * « Controle continu » = toute evaluation qui n'est pas un examen (devoir,
     * controle, tp, oral...). Le rattrapage LMD ne passe pas par une evaluation :
     * il est porte par la note de rattrapage de l'ECUE (noteEffectiveECUE).
     */
    public function calculerMoyenneECUE(
        int $etudiantId,
        int $matiereId,
        int $classeId,
        int $semestre,
        int $anneeUniversitaireId,
        ?\Illuminate\Support\Collection $preloadedNotes = null,
        ?LmdAcademicRuleProfile $profilConserve = null
    ): ?float {
        if ($preloadedNotes !== null) {
            $notes = $preloadedNotes;
        } else {
            $periodeVariants = $this->getPeriodeVariants($semestre);
            $notes = ESBTPNote::where('etudiant_id', $etudiantId)
                ->where('matiere_id', $matiereId)
                ->where('classe_id', $classeId)
                ->whereHas('evaluation', function ($q) use ($periodeVariants, $anneeUniversitaireId) {
                    $q->whereIn('periode', $periodeVariants)
                      ->where('annee_universitaire_id', $anneeUniversitaireId)
                      ->where('status', ESBTPEvaluation::STATUS_COMPLETED);
                })
                ->with('evaluation')
                ->get();
        }

        if ($this->generationTrace !== null) {
            $this->generationTrace['evaluations'][$matiereId] = [
                'mode' => 'aucune_evaluation', 'ponderation' => null, 'notes' => [],
            ];
        }
        if ($notes->isEmpty()) return null;

        $notes = $notes->filter(fn ($note) => $note->evaluation !== null);
        $profil = $profilConserve ?? $this->rules;
        $ponderee = $profil->ponderationAppliquee();
        if ($this->generationTrace !== null) {
            // Les mêmes objets déjà chargés que le calcul ; pas de lecture de notes supplémentaire.
            $this->generationTrace['evaluations'][$matiereId]['mode'] = $ponderee ? 'cc_examen' : 'coefficients';
            $this->generationTrace['evaluations'][$matiereId]['notes'] = $notes->map(static function ($note): array {
                $evaluation = $note->evaluation;
                return \App\Services\LMD\LmdGenerationSourceFreshness::projection(
                    (int) $note->id, (int) $evaluation->id, (string) $evaluation->type,
                    $note->note, (bool) $note->is_absent, $evaluation->bareme, $evaluation->coefficient
                );
            })->sortBy('note_id')->values()->all();
        }
        if (! $ponderee) {
            $moyenne = $this->moyenneParCoefficient($notes);

            return $moyenne === null ? null : round($moyenne, 2);
        }

        [$examens, $controles] = $notes->partition(fn ($note) => $note->evaluation->type === ESBTPEvaluation::TYPE_EXAMEN);
        $poidsCc = max(0.0, $profil->continuousAssessmentWeight());
        $poidsExamen = max(0.0, $profil->finalExamWeight());
        if ($this->generationTrace !== null) {
            $this->generationTrace['evaluations'][$matiereId]['ponderation'] = ['cc' => $poidsCc, 'examen' => $poidsExamen];
        }
        $parties = array_filter([
            [$this->moyenneParCoefficient($controles), $poidsCc],
            [$this->moyenneParCoefficient($examens), $poidsExamen],
        ], fn (array $partie) => $partie[0] !== null);
        $poids = array_sum(array_column($parties, 1));
        if ($parties === []) {
            return null;
        }
        if ($poids <= 0) {
            // Deux poids a zero : rien a ponderer, la moyenne simple reprend la main.
            if ($this->generationTrace !== null) {
                $this->generationTrace['evaluations'][$matiereId]['mode'] = 'repli_coefficients';
            }
            return round((float) $this->moyenneParCoefficient($notes), 2);
        }

        return round(array_sum(array_map(fn (array $p) => $p[0] * $p[1], $parties)) / $poids, 2);
    }

    /** Σ(note sur 20 × coefficient) / Σ coefficient, une absence comptant 0. */
    private function moyenneParCoefficient(\Illuminate\Support\Collection $notes): ?float
    {
        $totalPoints = 0;
        $totalCoeff = 0;

        foreach ($notes as $note) {
            // Une ligne sans valeur et sans absence déclarée ne constitue
            // pas un zéro. Une absence réelle conserve la règle LMD existante.
            if (! $note->is_absent && ! is_numeric($note->note)) {
                continue;
            }
            $eval = $note->evaluation;
            $bareme = $eval->bareme ?: 20;
            $coeffEval = $eval->coefficient ?: 1;

            $noteNormalisee = $note->is_absent ? 0 : (($note->note / $bareme) * 20);

            $totalPoints += $noteNormalisee * $coeffEval;
            $totalCoeff += $coeffEval;
        }

        return $totalCoeff == 0 ? null : $totalPoints / $totalCoeff;
    }

    /**
     * Calculer la moyenne generale ponderee par credits.
     *
     * Moyenne Generale = Σ(moyenne_ue × credits_ue) / Σ credits_ue
     */
    public function calculerMoyenneGenerale(array $resultatsUEs): ?float
    {
        $totalPoints = 0;
        $totalCredits = 0;

        foreach ($resultatsUEs as $resultat) {
            if ($resultat->moyenne !== null && $resultat->credit > 0) {
                $totalPoints += (float) $resultat->moyenne * $resultat->credit;
                $totalCredits += $resultat->credit;
            }
        }

        if ($totalCredits == 0) return null;

        return round($totalPoints / $totalCredits, 2);
    }

    /**
     * Appliquer la compensation inter-UE et calculer les credits capitalises.
     *
     * Regles:
     * - AQ: moyenne_ue >= seuil de validation → credits capitalises
     * - APC: minimum APC <= moyenne_ue < seuil ET moyenne_generale >= seuil
     * - NAQ: sinon → pas de credits
     */
    public function appliquerCompensation(array $resultatsUEs, ?float $moyenneGenerale): int
    {
        $politique = $this->rules->politiqueAcquisitionUE();
        if ($this->generationTrace !== null) {
            $this->generationTrace['acquisition'] = $politique->parametres();
        }
        $creditsCapitalises = 0;
        $apcIds = [];
        $naqIds = [];
        $aqIds = [];

        foreach ($resultatsUEs as $resultat) {
            if ($resultat->moyenne === null) continue;

            $statut = $politique->statut((float) $resultat->moyenne, $moyenneGenerale);
            if ($statut === ESBTPLMDResultatUE::STATUT_AQ) {
                $aqIds[] = $resultat->id;
                $creditsCapitalises += $resultat->credit;
            } elseif ($statut === ESBTPLMDResultatUE::STATUT_APC) {
                $apcIds[] = $resultat->id;
                $creditsCapitalises += $resultat->credit;
            } else {
                $naqIds[] = $resultat->id;
            }
        }

        if ($aqIds !== []) {
            ESBTPLMDResultatUE::whereIn('id', $aqIds)->update(['statut' => ESBTPLMDResultatUE::STATUT_AQ]);
        }
        if ($naqIds !== []) {
            ESBTPLMDResultatUE::whereIn('id', $naqIds)->update(['statut' => ESBTPLMDResultatUE::STATUT_NAQ]);
        }

        // Batch update APC au lieu d'un update par UE
        if (!empty($apcIds)) {
            ESBTPLMDResultatUE::whereIn('id', $apcIds)
                ->update(['statut' => ESBTPLMDResultatUE::STATUT_APC]);
        }

        return $creditsCapitalises;
    }

    /**
     * Calculer les rangs de tous les etudiants d'une classe pour un semestre.
     */
    public function calculerRangsClasse(int $classeId, int $anneeUniversitaireId, int $semestre): void
    {
        $bulletins = ESBTPLMDBulletin::where('classe_id', $classeId)->cohorteInterannuelle()
            ->where('annee_universitaire_id', $anneeUniversitaireId)
            ->where('semestre', $semestre)
            ->whereNotNull('moyenne_generale')
            ->orderByDesc('moyenne_generale')
            ->get();

        $effectif = $bulletins->count();
        $position = 0;
        $rang = 0;
        $lastMoyenne = null;

        foreach ($bulletins as $bulletin) {
            $position++;
            $moy = (float) $bulletin->moyenne_generale;
            if ($moy !== $lastMoyenne) {
                $rang = $position;
                $lastMoyenne = $moy;
            }
            if ($bulletin->is_published) {
                continue;
            }
            $bulletin->update([
                'rang' => $rang,
                'effectif' => $effectif,
            ]);
        }
    }

    /**
     * Calculer les stats promo (min/moy/max) pour chaque UE et ECUE.
     */
    public function calculerStatsPromo(int $classeId, int $anneeUniversitaireId, int $semestre): void
    {
        $bulletinIds = ESBTPLMDBulletin::where('classe_id', $classeId)->cohorteInterannuelle()
            ->where('annee_universitaire_id', $anneeUniversitaireId)
            ->where('semestre', $semestre)
            ->pluck('id');

        if ($bulletinIds->isEmpty()) return;

        // Les stats de promotion lisent toute la cohorte ; leur écriture ne
        // doit jamais retoucher les snapshots d'un bulletin déjà publié.
        $mutableBulletinIds = ESBTPLMDBulletin::whereIn('id', $bulletinIds)
            ->where('is_published', false)->pluck('id');

        // Stats par UE
        $statsUE = ESBTPLMDResultatUE::whereIn('bulletin_id', $bulletinIds)
            ->whereNotNull('moyenne')
            ->select('unite_enseignement_id')
            ->selectRaw('MIN(moyenne) as min_moy, AVG(moyenne) as avg_moy, MAX(moyenne) as max_moy')
            ->groupBy('unite_enseignement_id')
            ->get()
            ->keyBy('unite_enseignement_id');

        foreach ($statsUE as $ueId => $stat) {
            ESBTPLMDResultatUE::whereIn('bulletin_id', $mutableBulletinIds)
                ->where('unite_enseignement_id', $ueId)
                ->update([
                    'stat_min' => round($stat->min_moy, 2),
                    'stat_moy' => round($stat->avg_moy, 2),
                    'stat_max' => round($stat->max_moy, 2),
                ]);
        }

        // Stats par ECUE
        $statsECUE = ESBTPLMDResultatECUE::whereIn('bulletin_id', $bulletinIds)
            ->whereNotNull('moyenne')
            ->select('matiere_id')
            ->selectRaw('MIN(moyenne) as min_moy, AVG(moyenne) as avg_moy, MAX(moyenne) as max_moy')
            ->groupBy('matiere_id')
            ->get()
            ->keyBy('matiere_id');

        foreach ($statsECUE as $matiereId => $stat) {
            ESBTPLMDResultatECUE::whereIn('bulletin_id', $mutableBulletinIds)
                ->where('matiere_id', $matiereId)
                ->update([
                    'stat_min' => round($stat->min_moy, 2),
                    'stat_moy' => round($stat->avg_moy, 2),
                    'stat_max' => round($stat->max_moy, 2),
                ]);
        }

        // Rangs par ECUE
        $ecueIds = ESBTPLMDResultatECUE::whereIn('bulletin_id', $bulletinIds)
            ->distinct()->pluck('matiere_id');

        foreach ($ecueIds as $matiereId) {
            $resultats = ESBTPLMDResultatECUE::whereIn('bulletin_id', $bulletinIds)
                ->where('matiere_id', $matiereId)
                ->whereNotNull('moyenne')
                ->orderByDesc('moyenne')
                ->get();

            $position = 0;
            $rang = 0;
            $lastMoy = null;
            foreach ($resultats as $r) {
                $position++;
                $m = (float) $r->moyenne;
                if ($m !== $lastMoy) {
                    $rang = $position;
                    $lastMoy = $m;
                }
                if (! $mutableBulletinIds->contains($r->bulletin_id)) {
                    continue;
                }
                $r->update(['rang' => $rang]);
            }
        }
    }

    /**
     * Determiner la mention d'une UE selon sa moyenne.
     */
    public function determinerMentionUE(?float $moyenne): ?string
    {
        if ($moyenne === null) return null;

        $classification = app(AppreciationScaleService::class)->classificationFor($moyenne, 'lmd', '');
        $slug = $classification['slug'];

        return match (true) {
            in_array($slug, ['excellent', 'tres-bien'], true) => 'TB',
            $slug === 'bien' => 'B',
            $slug === 'assez-bien' => 'AB',
            $slug === 'passable' => 'P',
            $slug === 'insuffisant' => 'INS',
            default => 'F',
        };
    }

    /**
     * Determiner la decision de deliberation.
     */
    public function determinerDecisionDeliberation(
        ?float $moyenneGenerale,
        int $creditsCapitalises,
        int $creditsTotaux
    ): string {
        if ($moyenneGenerale === null) return '';

        $tauxCapitalisation = $creditsTotaux > 0
            ? ($creditsCapitalises / $creditsTotaux) * 100
            : 0;

        if ($tauxCapitalisation == 100 && $moyenneGenerale >= 16) {
            return 'Félicitations du jury';
        }
        if ($tauxCapitalisation == 100 && $moyenneGenerale >= 14) {
            return 'Tableau d\'honneur';
        }
        if ($tauxCapitalisation == 100 && $moyenneGenerale >= 12) {
            return 'Encouragement pour le travail fourni';
        }
        if ($tauxCapitalisation == 100) {
            return 'Passage';
        }
        if ($tauxCapitalisation >= 70) {
            return 'Passage conditionnel';
        }
        return 'Ajourné(e)';
    }

    /**
     * Trouver l'enseignant d'un ECUE pour une classe donnee.
     */
    protected function getEnseignantForECUE(int $matiereId, int $classeId, int $anneeUniversitaireId, ?\Illuminate\Support\Collection $enseignantMap = null): ?int
    {
        if ($enseignantMap !== null) {
            return $enseignantMap->get($matiereId);
        }

        // Chercher dans les evaluations completees
        $eval = ESBTPEvaluation::where('matiere_id', $matiereId)
            ->where('classe_id', $classeId)
            ->where('annee_universitaire_id', $anneeUniversitaireId)
            ->whereNotNull('enseignant_id')
            ->first();

        return $eval?->enseignant_id;
    }

    /**
     * Preparer les donnees pour le rendu du bulletin PDF/preview.
     */
    public function preparerDonneesBulletin(ESBTPLMDBulletin $bulletin): array
    {
        $bulletin->load([
            'etudiant',
            'classe.niveau',
            'classe.filiere',
            'parcours.mention.domaine',
            'parcours.filiere',
            'anneeUniversitaire',
            'resultatsUEs.uniteEnseignement',
            'resultatsUEs.resultatsECUEs.matiere',
            'resultatsUEs.resultatsECUEs.enseignant',
            'deliberation',
        ]);

        // Les snapshots historiques peuvent encore contenir le code court de la
        // filière dans le parcours ("LICENCE 1 BU BÂTIMENT..."). Ce code est un
        // identifiant technique et ne doit jamais sortir sur le document officiel.
        $parcoursLabelBulletin = $bulletin->parcours
            ? $bulletin->parcours->nettoyerLabelBulletin($bulletin->parcours_label)
            : $bulletin->parcours_label;

        // Bulletin field visibility & labels (configurable per tenant)
        $bulletinFields = [
            ['key' => 'domaine', 'show' => $this->getSetting('lmd_bulletin_show_domaine', '1') == '1', 'label' => $this->libelleOuVocabulaire('lmd_bulletin_label_domaine', $this->vocabulaire->natureDe($bulletin->parcours?->mention?->domaine)), 'value' => $bulletin->domaine_label],
            ['key' => 'mention', 'show' => $this->getSetting('lmd_bulletin_show_mention', '1') == '1', 'label' => $this->libelleOuVocabulaire('lmd_bulletin_label_mention', $this->vocabulaire->mention()), 'value' => $bulletin->mention_label],
            ['key' => 'specialite', 'show' => $this->getSetting('lmd_bulletin_show_specialite', '0') == '1', 'label' => $this->getSetting('lmd_bulletin_label_specialite', 'SPÉCIALITÉ'), 'value' => $bulletin->specialite_label ?? ''],
            ['key' => 'parcours', 'show' => $this->getSetting('lmd_bulletin_show_parcours', '1') == '1', 'label' => $this->libelleOuVocabulaire('lmd_bulletin_label_parcours', $this->vocabulaire->parcours()), 'value' => $parcoursLabelBulletin],
        ];

        // Un bulletin est un snapshot, mais son ordre doit rester celui de la
        // maquette officielle : ni l'ordre d'insertion des résultats, ni le nom
        // alphabétique des UE ne constituent un ordre pédagogique.
        $ordreUes = $bulletin->parcours_id
            ? DB::table('esbtp_lmd_parcours_ue')
                ->where('parcours_id', $bulletin->parcours_id)
                ->where('semestre', $bulletin->semestre)
                ->pluck('ordre', 'unite_enseignement_id')
                ->all()
            : [];
        $ordreEcues = DB::table('esbtp_ue_matiere')
            ->whereIn('unite_enseignement_id', $bulletin->resultatsUEs->pluck('unite_enseignement_id')->filter())
            ->get(['unite_enseignement_id', 'matiere_id', 'ordre_bulletin'])
            ->mapWithKeys(fn ($ligne) => [$ligne->unite_enseignement_id . ':' . $ligne->matiere_id => $ligne->ordre_bulletin])
            ->all();

        $resultatsUes = $bulletin->resultatsUEs
            ->sortBy(fn ($resultat) => $ordreUes[$resultat->unite_enseignement_id] ?? $resultat->uniteEnseignement?->ordre ?? PHP_INT_MAX)
            ->values()
            ->map(function ($resultat) use ($ordreEcues) {
                // Les résultats ECUE ont été créés dans l'ordre de calcul ; les
                // snapshots historiques peuvent toutefois avoir un autre ordre.
                // La relation matière porte le code, qui est le repli stable si
                // la maquette n'a pas encore renseigné ordre_bulletin.
                $resultat->setRelation('resultatsECUEs', $resultat->resultatsECUEs
                    ->sortBy(fn ($ecue) => sprintf('%08d:%s', $ordreEcues[$resultat->unite_enseignement_id . ':' . $ecue->matiere_id] ?? PHP_INT_MAX, $ecue->matiere?->code ?? ''))
                    ->values());

                return $resultat;
            });

        return [
            'bulletin' => $bulletin,
            'etudiant' => $bulletin->etudiant,
            'classe' => $bulletin->classe,
            'annee' => $bulletin->anneeUniversitaire,
            'parcours' => $bulletin->parcours,
            'domaine' => $bulletin->domaine_label,
            'mention' => $bulletin->mention_label,
            'parcours_label' => $parcoursLabelBulletin,
            'niveau' => $bulletin->niveau,
            'semestre' => $bulletin->semestre,
            'resultats_ues' => $resultatsUes,
            'moyenne_generale' => $bulletin->moyenne_generale,
            'mention_generale' => $bulletin->mention_generale,
            'credits_capitalises' => $bulletin->credits_capitalises,
            'credits_totaux' => $bulletin->credits_totaux,
            'rang' => $bulletin->rang,
            'effectif' => $bulletin->effectif,
            'decision' => $bulletin->decision_deliberation,
            'deliberation' => $bulletin->deliberation,
            'bulletin_fields' => $bulletinFields,
        ];
    }
}
