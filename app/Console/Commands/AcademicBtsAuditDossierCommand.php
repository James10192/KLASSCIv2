<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\AcademicPilotage\Services\AcademicReferenceApprovals;
use App\Services\Reinscription\BtsApprovedAnnualEvidence;
use App\Services\Reinscription\BtsRetainedAbsenceEvidence;
use App\Services\Reinscription\BtsRetainedDispenseEvidence;
use App\Services\Reinscription\BtsRetainedEvaluationEvidence;
use App\Services\Reinscription\BtsRetainedResultEvidence;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class AcademicBtsAuditDossierCommand extends Command
{
    protected $signature = 'academique:auditer-dossier-bts
        {--inscription= : ID exact de l inscription active}
        {--annee= : ID exact de l année}
        {--reference-s1= : Référence approuvée S1}
        {--approval-s1= : Approbation S1}
        {--empreinte-s1= : Empreinte SHA-256 S1}
        {--reference-s2= : Référence approuvée S2}
        {--approval-s2= : Approbation S2}
        {--empreinte-s2= : Empreinte SHA-256 S2}
        {--exiger-evaluations : Bloquer la simulation si les évaluations vivantes ne concordent pas}
        {--exiger-absences : Bloquer la simulation si les compteurs ne concordent pas avec les sources actuelles}';

    protected $description = 'Auditer un dossier BTS de cette instance, sans publication ni décision officielle.';

    public function handle(BtsApprovedAnnualEvidence $lecteur, AcademicReferenceApprovals $approvals, BtsRetainedResultEvidence $resultats, BtsRetainedEvaluationEvidence $evaluations, BtsRetainedDispenseEvidence $dispenses, BtsRetainedAbsenceEvidence $absences): int
    {
        $ids = [];
        foreach (['inscription', 'annee', 'reference-s1', 'approval-s1', 'reference-s2', 'approval-s2'] as $cle) {
            $ids[$cle] = filter_var($this->option($cle), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($ids[$cle] === false) {
                $this->error('Identifiants exacts et positifs requis : '.$cle);

                return self::INVALID;
            }
        }
        $refs = [];
        foreach (['s1', 's2'] as $s) {
            $hash = $this->option('empreinte-'.$s);
            if (! is_string($hash) || preg_match('/\A[a-f0-9]{64}\z/', $hash) !== 1) {
                $this->error('Empreinte SHA-256 exacte requise : '.$s);

                return self::INVALID;
            }
            $refs[$s] = ['reference_id' => $ids['reference-'.$s], 'approval_id' => $ids['approval-'.$s], 'empreinte' => $hash];
        }

        try {
            $rapport = DB::transaction(function () use ($lecteur, $approvals, $resultats, $evaluations, $dispenses, $absences, $ids, $refs): array {
                $preuve = $lecteur->lire($ids['inscription'], $ids['annee'], $refs['s1'], $refs['s2']);
                $rapport = [
                    'scope' => 'diagnostic_bts_non_officiel',
                    'inscription_id' => $preuve['inscription_id'], 'annee_universitaire_id' => $preuve['annee_universitaire_id'],
                    'source_parcours' => $preuve['source_parcours'], 'oriente' => $preuve['oriente'],
                    'sources_notes_verifiees' => false, 'assiduite_verifiee' => false, 'decision_officielle' => false,
                    'simulation_moyennes' => null, 'blocages' => [],
                    'evaluations_exigees' => (bool) $this->option('exiger-evaluations'),
                    'absences_exigees' => (bool) $this->option('exiger-absences'),
                ];
                $notes = [];
                foreach (['semestre1', 'semestre2'] as $periode) {
                    $semestre = $preuve[$periode];
                    // Pas de détail nominatif ni de lignes de notes en sortie.
                    $rapport[$periode] = array_intersect_key($semestre, array_flip([
                        'classe_id', 'bulletin_id', 'reference_id', 'approval_id', 'empreinte',
                        'mode_moyenne_conserve', 'moyenne_brute_rejouee', 'concordance_assiduite_enregistree',
                    ]));
                    $controle = $resultats->lire($semestre);
                    $rapport[$periode]['concordance_resultats_actifs'] = $controle;
                    foreach ($controle['anomalies'] as $motif) {
                        $rapport['blocages'][] = $periode.':'.$motif;
                    }
                    $controleDispenses = $dispenses->lire($semestre);
                    $rapport[$periode]['concordance_dispenses_actives'] = $controleDispenses;
                    foreach ($controleDispenses['anomalies'] as $motif) {
                        $rapport['blocages'][] = $periode.':'.$motif;
                    }
                    $controleEvaluations = $evaluations->lire($semestre);
                    $rapport[$periode]['concordance_evaluations_vivantes'] = $controleEvaluations;
                    if ($rapport['evaluations_exigees'] && ! $controleEvaluations['concordance']) {
                        foreach ($controleEvaluations['anomalies'] as $motif) {
                            $rapport['blocages'][] = $periode.':'.$motif;
                        }
                    }
                    $controleAbsences = $absences->lire($semestre, $preuve['classe_s1'] === $preuve['classe_s2']);
                    $rapport[$periode]['concordance_absences_actuelles'] = $controleAbsences;
                    if ($rapport['absences_exigees'] && ! $controleAbsences['concordance']) {
                        $rapport['blocages'][] = $periode.':'.$controleAbsences['motif'];
                    }
                    $assiduite = $semestre['concordance_assiduite_enregistree'];
                    if (! $assiduite['concordance']) {
                        $rapport['blocages'][] = $periode.':'.$assiduite['motif'];

                        continue;
                    }
                    $note = $assiduite['moyenne_avec_assiduite'];
                    // La politique de simulation actuelle n'accepte que [0,20].
                    // Ne pas tronquer une moyenne produite par le barème.
                    if ($note < 0 || $note > 20) {
                        $rapport['blocages'][] = $periode.':moyenne_avec_assiduite_hors_bareme_simulation';

                        continue;
                    }
                    $notes[$periode] = $note;
                }
                if ($rapport['blocages'] !== []) {
                    return $rapport;
                }

                $politique = $approvals->politiquePourCalcul($refs['s2']['reference_id'], $refs['s2']['approval_id'],
                    $refs['s2']['empreinte'], $preuve['classe_s2'], $ids['annee'], 'semestre2', 'decision_bts');
                $simulation = $politique['politique']->simuler($notes['semestre1'], $notes['semestre2'], $preuve['oriente']);
                // Aucun conseil, aucune décision, aucun nombre d'échecs supposé.
                $rapport['simulation_moyennes'] = array_intersect_key($simulation, array_flip([
                    'moyenne_annuelle', 'moyenne_decision', 'source_conseil', 'mode_conseil',
                ]));

                return $rapport;
            });
        } catch (HttpExceptionInterface|\InvalidArgumentException|\RuntimeException|\JsonException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->line(json_encode($rapport, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return $rapport['blocages'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
