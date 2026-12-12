<?php

namespace App\Jobs;

use App\Domain\Notes\TraceSaisieMoyenne;
use App\Models\ESBTPBulletin;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPNote;
use App\Models\ESBTPResultat;
use App\Services\BulletinService;
use App\Services\NoteCalculationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Recalcule la moyenne d'un (étudiant, matière, période, année) à partir
 * des notes courantes en base, met à jour `esbtp_resultats`, touche le
 * bulletin éventuel et logge l'opération dans `esbtp_resultats_recompute_log`.
 *
 * Déclenché automatiquement par {@see \App\Observers\ESBTPNoteObserver}
 * (saved/deleted) et manuellement via `php artisan notes:recompute`.
 *
 * Le calcul est délégué à {@see NoteCalculationService::studentMatiereAverageOrNull()}
 * pour garantir l'unicité de la formule (même calcul que UI premier-ordre,
 * preview impact bulletin, et bulletins finaux). Voir le service pour les
 * garanties algorithmiques (inclusion notes 0, exclusion absents, etc.).
 * Une matière sans note comptable (absences seulement) prend la valeur du
 * réglage {@see NoteCalculationService::moyenneSansNoteComptable()}.
 *
 * NB : on ne passe PAS par {@see \App\Services\BulletinService::genererDonneesBulletin()}
 * car cette méthode exige une configuration bulletin préexistante (matières
 * générales/techniques + professeurs) et lève une exception sinon — pas
 * adapté à un trigger en background.
 */
class RecomputeStudentResultatJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Nombre de tentatives en cas d'échec (transient DB error, lock, etc.). */
    public int $tries = 3;

    /**
     * Délai en secondes entre tentatives (Laravel queue convention).
     *
     * @var array<int, int>
     */
    public array $backoff = [30, 60, 120];

    /** Timeout du job en secondes. */
    public int $timeout = 60;

    /**
     * @param  string  $source  observer | command | manual | cli | deplacement | ponderation
     * @param  int|null  $triggeredBy  user_id à l'origine du recalcul (peut être null en queue async)
     */
    public function __construct(
        public int $etudiantId,
        public int $classeId,
        public int $matiereId,
        public int $anneeUniversitaireId,
        public string $periode,
        public string $source = 'observer',
        public ?int $triggeredBy = null,
    ) {
        // File dédiée pour ne pas mélanger avec emails / relances critiques.
        $this->onQueue('default');
    }

    /**
     * Tags Horizon / queue:work pour faciliter le filtrage.
     *
     * @return array<int,string>
     */
    public function tags(): array
    {
        return [
            'notes',
            'recompute',
            "etudiant:{$this->etudiantId}",
            "matiere:{$this->matiereId}",
            "source:{$this->source}",
        ];
    }

    public function handle(NoteCalculationService $calc): bool
    {
        // Le worker ignore ce retour ; le recalcul synchrone doit distinguer
        // un refus métier d'un calcul réellement exécuté.
        try {
            return DB::transaction(function () use ($calc): bool {
                // Le dossier existe même lorsqu'aucun résultat n'a encore
                // été créé. Même verrou que les saisies manuelles BTS.
                if (! ESBTPEtudiant::withTrashed()->whereKey($this->etudiantId)->lockForUpdate()->first(['id'])) {
                    return false;
                }

                // La forme sous laquelle l'agregat est ECRIT et relu.
                $periode = ESBTPEvaluation::periodeCanonique($this->periode);

                // 1. Les notes que le calcul comptera, par la requete PARTAGEE avec le
                //    garde du deplacement. Elles etaient chargees ici et recomptees
                //    ailleurs par un `exists()` qui ignorait les absences : voir
                //    `ESBTPNote::deLaCoordonnee()`.
                $notes = ESBTPNote::deLaCoordonnee($this->etudiantId, [
                    'classe_id' => $this->classeId,
                    'matiere_id' => $this->matiereId,
                    'annee_universitaire_id' => $this->anneeUniversitaireId,
                    'periode' => $periode,
                ])
                    ->with('evaluation:id,bareme,coefficient,periode,classe_id,matiere_id,annee_universitaire_id,status')
                    ->get();

                // 2. Calculer la moyenne pondérée normalisée /20 via le service unifié
                //    (même formule que l'UI temps réel et BulletinService — anti-divergence).
                //    Aucune note comptable (absences seulement) : la valeur que
                //    l'etablissement a choisie — 0 par defaut, `null` s'il les ecarte.
                $moyenneApres = $calc->studentMatiereAverageOrNull(ESBTPNote::enChargeUtilePourLeCalcul($notes))
                    ?? $calc->moyenneSansNoteComptable();

                // 3. Récupérer la moyenne actuelle (avant) pour audit et refuser
                // les doublons actifs sans choisir arbitrairement une ligne.
                $lignes = ESBTPResultat::query()
                    ->where('etudiant_id', $this->etudiantId)
                    ->where('classe_id', $this->classeId)
                    ->where('matiere_id', $this->matiereId)
                    ->where('annee_universitaire_id', $this->anneeUniversitaireId)
                    ->periodeMetier($periode)
                    ->orderBy('id')
                    ->limit(2)
                    ->lockForUpdate()
                    ->get();

                if ($lignes->count() > 1) {
                    Log::warning('RecomputeStudentResultatJob: doublons actifs, recalcul refuse', [
                        'etudiant_id' => $this->etudiantId,
                        'classe_id' => $this->classeId,
                        'matiere_id' => $this->matiereId,
                        'annee_universitaire_id' => $this->anneeUniversitaireId,
                        'periode' => $periode,
                    ]);

                    return false;
                }
                $resultatExistant = $lignes->first();
                if ($resultatExistant && $resultatExistant->periode !== $periode) {
                    Log::warning('RecomputeStudentResultatJob: periode historique non canonique, recalcul refuse', [
                        'etudiant_id' => $this->etudiantId,
                        'classe_id' => $this->classeId,
                        'matiere_id' => $this->matiereId,
                        'annee_universitaire_id' => $this->anneeUniversitaireId,
                        'periode' => $periode,
                    ]);

                    return false;
                }

                $etatAvant = $resultatExistant ? TraceSaisieMoyenne::etat($resultatExistant) : null;
                $moyenneAvant = $resultatExistant?->moyenne !== null
                    ? (float) $resultatExistant->moyenne
                    : null;

                // 4. Plus AUCUNE note sur la coordonnee : on n'ecrit rien. C'est ici
                //    qu'arrive la suppression de la DERNIERE note, par l'observateur,
                //    qui ne traverse pas le garde de `PerimetreDeRecalcul`. Il n'y a
                //    plus rien a moyenner : ecrire 0/20 inventerait une note que le
                //    bulletin imposerait par la preseance de la ligne enregistree.
                //    La ligne reste ; sans aucune note, le pre-controle de la
                //    generation des bulletins la liste a la suppression.
                //
                //    Il reste des notes, mais toutes absentes : le recalcul se fait,
                //    et la moyenne tombe a 0 — par defaut. C'est la decision ecrite de
                //    `PerimetreDeRecalcul::recalculerUnCouple()` : le geste de
                //    l'enseignant fixe la moyenne. Ce garde-ci ne la contredit pas.
                //    Un etablissement qui ecarte les absences seules le dit par
                //    reglage : voir l'etape 4 bis.
                if ($notes->isEmpty()) {
                    $contexte = [
                        'etudiant_id' => $this->etudiantId,
                        'classe_id' => $this->classeId,
                        'matiere_id' => $this->matiereId,
                        'periode' => $periode,
                        'source' => $this->source,
                    ];

                    $resultatExistant
                        ? Log::warning('RecomputeStudentResultatJob: plus aucune note, moyenne enregistree laissee en place', $contexte + ['moyenne_conservee' => $moyenneAvant])
                        : Log::info('RecomputeStudentResultatJob: aucune note, aucune ligne, rien ecrit', $contexte);

                    return false;
                }

                // 4 bis. Absences seulement, et l'etablissement les ecarte : la
                //    matiere n'a PAS de moyenne. Une ligne restee en place l'emporterait
                //    sur les notes (preseance de la ligne enregistree) avec une valeur
                //    que plus rien ne justifie — un 12 d'avant l'absence, par exemple.
                //    Elle est retiree en douceur (`SoftDeletes`, auditee par OwenIt),
                //    jamais laissee ni remise a 0.
                if ($moyenneApres === null) {
                    if ($resultatExistant) {
                        if (! $resultatExistant->delete()) {
                            throw new \RuntimeException('Retrait par recalcul non enregistré.');
                        }
                        TraceSaisieMoyenne::enregistrer([TraceSaisieMoyenne::recalcul(
                            $resultatExistant, $etatAvant, true, $this->triggeredBy)]);
                        $this->touchBulletinIfExists($periode);
                    }

                    Log::warning('RecomputeStudentResultatJob: absences seulement, ecartees par reglage — aucune moyenne', [
                        'etudiant_id' => $this->etudiantId,
                        'classe_id' => $this->classeId,
                        'matiere_id' => $this->matiereId,
                        'periode' => $periode,
                        'moyenne_retiree' => $moyenneAvant,
                        'source' => $this->source,
                    ]);

                    return true;
                }

                // 5. Réutiliser la ligne verrouillée, sans seconde recherche.
                $resultat = $resultatExistant ?? new ESBTPResultat([
                    'etudiant_id' => $this->etudiantId,
                    'classe_id' => $this->classeId,
                    'matiere_id' => $this->matiereId,
                    'periode' => $periode,
                    'annee_universitaire_id' => $this->anneeUniversitaireId,
                ]);
                $resultat->fill([
                    'moyenne' => $moyenneApres,
                    'coefficient' => $resultatExistant?->coefficient ?? $this->coefficientDeLaMaquette($periode),
                    'appreciation' => $calc->getMention($moyenneApres),
                    'updated_by' => $this->triggeredBy,
                    'created_by' => $resultatExistant?->created_by ?? $this->triggeredBy,
                ]);
                if (! $resultat->save()) {
                    throw new \RuntimeException('Résultat du recalcul non enregistré.');
                }
                TraceSaisieMoyenne::enregistrer([TraceSaisieMoyenne::recalcul(
                    $resultat, $etatAvant, false, $this->triggeredBy)]);

                // 6. Signaler au bulletin existant que ses sources ont changé.
                $this->touchBulletinIfExists($periode);

                // 7. Conserver l'audit dédié dans la même transaction.
                $this->writeAuditLog($moyenneAvant, $moyenneApres, $periode);

                Log::info('RecomputeStudentResultatJob: recompute done', [
                    'etudiant_id' => $this->etudiantId,
                    'matiere_id' => $this->matiereId,
                    'periode' => $periode,
                    'moyenne_avant' => $moyenneAvant,
                    'moyenne_apres' => $moyenneApres,
                    'source' => $this->source,
                ]);

                return true;
            });
        } catch (\Illuminate\Validation\ValidationException $e) {
            // REFUS DELIBERE, PAS UNE PANNE — donc pas de rejeu. Le garde de
            // `ESBTPResultat` refuse d'enregistrer une moyenne sur une matiere
            // etrangere au systeme academique de la classe. Ce refus est
            // DEFINITIF : le relancer trois fois (`$tries = 3`) puis l'empiler
            // dans `failed_jobs` ne le rendra jamais valide, et remplirait la
            // table a chaque enregistrement d'une des notes heritees — 34 sur la
            // seule `TPGC641` d'Abidjan. On le journalise et on rend la main.
            Log::warning('RecomputeStudentResultatJob: recalcul refuse — matiere etrangere au systeme academique de la classe', [
                'etudiant_id' => $this->etudiantId,
                'matiere_id' => $this->matiereId,
                'classe_id' => $this->classeId,
                'periode' => $this->periode,
                'error' => $e->getMessage(),
            ]);

            return false;
        } catch (\Throwable $e) {
            Log::error('RecomputeStudentResultatJob: failed', [
                'etudiant_id' => $this->etudiantId,
                'matiere_id' => $this->matiereId,
                'periode' => $this->periode,
                'error' => $e->getMessage(),
            ]);

            throw $e; // laisse le mécanisme de retry agir
        }
    }


    /**
     * Touche updated_at du bulletin associé (s'il existe) pour signaler
     * "données sources modifiées → bulletin à régénérer".
     *
     * Par une requête, pas par `$bulletin->touch()` : `touch()` passe par
     * l'événement `updated`, et comme `updated_at` n'est pas dans la liste
     * blanche d'audit du bulletin, chaque note enregistrée écrivait une ligne
     * « Bulletin updated » vide dans le journal (`empty_values` vaut true).
     * C'est l'une des deux causes des 62 099 « Bulletin updated » relevés en
     * 30 jours sur esbtp-abidjan, avec le reclassement en cascade ; la part
     * de chacune n'est pas mesurée. Aucun écouteur ne lit cet événement.
     */
    private function touchBulletinIfExists(string $periode): void
    {
        ESBTPBulletin::query()
            ->where('etudiant_id', $this->etudiantId)
            ->where('classe_id', $this->classeId)
            ->where('annee_universitaire_id', $this->anneeUniversitaireId)
            ->where('periode', $periode)
            ->update(['updated_at' => now()]);
    }

    /**
     * Écrit la ligne d'audit. On wrap dans un try/catch pour ne JAMAIS
     * faire planter le recompute à cause d'un échec d'audit.
     */
    private function writeAuditLog(?float $moyenneAvant, float $moyenneApres, string $periode): void
    {
        try {
            DB::table('esbtp_resultats_recompute_log')->insert([
                'etudiant_id' => $this->etudiantId,
                'classe_id' => $this->classeId,
                'matiere_id' => $this->matiereId,
                'periode' => $periode,
                'annee_universitaire_id' => $this->anneeUniversitaireId,
                'moyenne_avant' => $moyenneAvant,
                'moyenne_apres' => $moyenneApres,
                'source' => $this->source,
                'triggered_by' => $this->triggeredBy,
                'recomputed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Ce rattrapage a longtemps ete muet sur l'essentiel : il taisait la
            // `source`, qui est precisement ce qui faisait echouer l'INSERT quand
            // la colonne etait une enumeration fermee. Resultat, 53 echecs dans
            // une seule suite de tests sans que rien ne dise lesquels ni pourquoi.
            // Un rattrapage qui degrade doit nommer ce qu'il a rattrape.
            Log::warning('RecomputeStudentResultatJob: audit log write failed', [
                'error' => $e->getMessage(),
                'source' => $this->source,
                'etudiant_id' => $this->etudiantId,
                'classe_id' => $this->classeId,
                'matiere_id' => $this->matiereId,
                'periode' => $periode,
            ]);
        }
    }

    /**
     * Le coefficient que la maquette declare pour ce couple, et non `1`.
     *
     * CE `?? 1` COUTAIT PLUS CHER QU'IL N'EN AVAIT L'AIR, et ce n'etait pas
     * visible d'ici. La ligne qu'ecrit ce job est relue par
     * `BtsCurrentResultSnapshotService`, qui PREFERE le coefficient stocke au
     * coefficient configure — a juste titre quand une personne l'a saisi, mais
     * personne ne l'avait saisi : ce job l'avait seme. L'ecran « Modifier les
     * moyennes » affichait donc `1` sur un onglet de semestre quoi que la
     * maquette declare, et le reenregistrait.
     *
     * CE QUE CE CHANGEMENT NE TOUCHE PAS. Le `??` court-circuite des qu'une
     * ligne existe : seules changent les lignes NEUVES. Une premiere version de
     * ce chantier a reporte la correction en invoquant « elle change des valeurs
     * deja enregistrees » ; c'etait faux, et le report ne protegeait rien.
     *
     * ET CE QU'IL NE REPARE PAS. `esbtp_resultats.coefficient` est
     * `decimal(5,2) NOT NULL DEFAULT 1.00` : un `1,00` deja en base peut etre
     * un choix de l'ecole, l'ancien `?? 1` de ce job, ou le defaut SQL, et
     * rien ne les distingue de facon fiable. Dire « rien de ce qu'une ecole a
     * saisi n'est reecrit » serait donc flatteur : on ne sait pas ce qu'elle a
     * saisi. Le parc installe garde ses valeurs, justes ou fausses, jusqu'a la
     * regeneration d'un bulletin (`BulletinService::persistResultats()` les
     * reecrit depuis la maquette) ou une saisie manuelle.
     *
     * UN REPERE PARTIEL EXISTE QUAND MEME, et l'ignorer serait l'exces
     * inverse : `esbtp_resultats_recompute_log`, ecrite par ce job DANS LA
     * MEME TRANSACTION depuis mai 2026, dit quelles lignes il a touchees, avec
     * leur `source` et leur `triggered_by`. Elle ne stocke PAS le coefficient
     * et ne couvre pas l'anterieur a mai 2026 — elle ne tranche donc pas, mais
     * elle reduit le champ. Une phrase qui declare inconnaissable ce dont le
     * depot a l'outil partiel ferme l'enquete aussi surement qu'une phrase qui
     * absout.
     *
     * LE REPLI EST LARGE A DESSEIN. `coefficientOrDefault()` ne rattrape que
     * `CoefficientMissingException` ; `getCoefficientForCombination()` peut
     * aussi lever un `RuntimeException` nu (« Classe invalide ») pour une
     * classe sans filiere ni niveau. Ici, une exception ferait echouer un job
     * de file avec ses trois tentatives, pour une valeur dont `1` est un repli
     * acceptable : on rattrape donc tout, et on le DIT.
     */
    private function coefficientDeLaMaquette(string $periode): float
    {
        try {
            return app(BulletinService::class)->coefficientOrDefault(
                $this->matiereId,
                $this->classeId,
                $this->anneeUniversitaireId,
                $periode,
                $this->etudiantId,
            );
        } catch (\Throwable $e) {
            Log::warning('RecomputeStudentResultatJob : coefficient introuvable, repli sur 1.', [
                'matiere_id' => $this->matiereId,
                'classe_id' => $this->classeId,
                'periode' => $periode,
                'raison' => $e->getMessage(),
            ]);

            return 1.0;
        }
    }
}
