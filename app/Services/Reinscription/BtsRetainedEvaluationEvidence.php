<?php

declare(strict_types=1);

namespace App\Services\Reinscription;

use App\Services\BulletinService;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Concordance avec les évaluations vivantes ; ne certifie pas leur état historique. */
final class BtsRetainedEvaluationEvidence
{
    public function __construct(private readonly BulletinService $bulletins) {}

    public function lire(array $semestre): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Une transaction du consommateur est obligatoire.');
        }

        $aliases = $this->bulletins->periodeAliases($semestre['periode']);
        // Classe physique exacte déjà résolue et approuvée par le lecteur annuel.
        // Pas de choix de classe à partir des notes ni de repli sur une autre classe.
        $notes = DB::table('esbtp_notes as n')->join('esbtp_evaluations as e', 'e.id', '=', 'n.evaluation_id')
            ->where('n.etudiant_id', $semestre['etudiant_id'])
            ->where('e.classe_id', $semestre['classe_id'])
            ->where('e.annee_universitaire_id', $semestre['annee_universitaire_id'])
            ->whereIn('e.periode', $aliases)->where('e.status', '!=', 'cancelled')
            ->whereNull('n.deleted_at')->whereNull('n.archived_at')->whereNull('e.deleted_at')
            ->orderBy('n.id')->limit(2001)->lockForUpdate()
            ->get(['n.id', 'n.evaluation_id', 'n.matiere_id as matiere_note', 'n.classe_id as classe_note',
                'n.note', 'n.is_absent', 'e.matiere_id', 'e.periode', 'e.bareme', 'e.coefficient']);
        $rapport = ['concordance' => false, 'matieres_rejouees' => 0, 'notes_absentes' => 0,
            'dispenses_non_verifiees' => 0, 'anomalies' => [], 'provenance_historique_verifiee' => false];
        if ($notes->count() > 2000) {
            $rapport['anomalies'][] = 'volume_evaluations_excessif';

            return $rapport;
        }

        $lignes = collect($semestre['lignes'])->keyBy('matiere_id');
        $parMatiere = [];
        $vues = [];
        foreach ($notes as $note) {
            $id = (int) $note->matiere_id;
            if (! in_array($note->periode, $aliases, true)
                || (int) $note->matiere_note !== $id
                || (int) $note->classe_note !== $semestre['classe_id']) {
                $rapport['anomalies'][] = 'coordonnees_note_incoherentes';

                continue;
            }
            if (isset($vues[$note->evaluation_id])) {
                $rapport['anomalies'][] = 'notes_evaluation_ambigues';

                continue;
            }
            $vues[$note->evaluation_id] = true;
            if (! $lignes->has($id)) {
                $rapport['anomalies'][] = 'evaluation_hors_bulletin';

                continue;
            }
            if ((bool) $note->is_absent) {
                $rapport['notes_absentes']++;

                continue;
            }
            if (! self::nombre($note->note) || ! self::nombre($note->bareme) || ! self::nombre($note->coefficient)
                || (float) $note->bareme <= 0 || (float) $note->coefficient <= 0
                || (float) $note->note < 0 || (float) $note->note > (float) $note->bareme) {
                $rapport['anomalies'][] = 'note_ou_bareme_invalide';

                continue;
            }
            $parMatiere[$id][] = ['note' => (float) $note->note, 'bareme' => (float) $note->bareme,
                'coefficient' => (float) $note->coefficient, 'is_absent' => false];
        }
        foreach ($lignes as $id => $ligne) {
            if ($ligne->statut === 'dispense') {
                $rapport['dispenses_non_verifiees']++;

                continue;
            }
            $moyenne = $this->bulletins->computeMoyenneFromNotesData($parMatiere[$id] ?? []);
            if ($moyenne === null) {
                // Une moyenne manuelle peut être légitime ; ne pas l'inventer.
                $rapport['anomalies'][] = 'moyenne_sans_evaluation_comptable';

                continue;
            }
            if (! is_finite($moyenne) || $moyenne !== round((float) $ligne->moyenne, 2)) {
                $rapport['anomalies'][] = 'moyenne_evaluations_divergente';

                continue;
            }
            $rapport['matieres_rejouees']++;
        }

        $rapport['anomalies'] = array_values(array_unique($rapport['anomalies']));
        $rapport['concordance'] = $rapport['anomalies'] === [] && $rapport['dispenses_non_verifiees'] === 0;

        return $rapport;
    }

    private static function nombre(mixed $valeur): bool
    {
        return is_numeric($valeur) && is_finite((float) $valeur);
    }
}
