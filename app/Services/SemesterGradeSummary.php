<?php

namespace App\Services;

use App\Models\ESBTPClasse;
use App\Models\ESBTPNote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SemesterGradeSummary
{
    private static function emptyStats(): array
    {
        return [
            'evaluations' => 0, 'vides' => 0, 'partielles' => 0,
            'notes' => 0, 'absences' => 0, 'hors_bareme' => 0,
            'tranches' => [0, 0, 0, 0], 'somme' => 0.0,
        ];
    }

    public static function emptyReport(): array
    {
        return ['stats' => self::finish(self::emptyStats()), 'matieres' => []];
    }

    // Une seule ligne par évaluation, y compris celles sans aucune saisie.
    // Les absences comptent comme saisies mais ne valent jamais zéro dans la moyenne.
    public function build(Builder $exams, Collection $effectifs, bool $annuel = false): array
    {
        $valid = 'n.is_absent = 0 AND e.bareme > 0 AND n.note BETWEEN 0 AND e.bareme';
        // Les notes et barèmes ont deux décimales. Comparer les centièmes
        // sans division évite que SQLite classe 3,64 / 5,20 juste sous 14.
        $points = '20 * ROUND(n.note * 100)';
        $scale = 'ROUND(e.bareme * 100)';
        $score = '20.0 * CAST(n.note AS DECIMAL(20, 12)) / NULLIF(e.bareme, 0)';
        $query = DB::query()->fromSub($exams->select('id', 'classe_id', 'matiere_id', 'bareme'), 'e')
            ->leftJoinSub(ESBTPNote::select('evaluation_id', 'note', 'is_absent'), 'n', 'n.evaluation_id', '=', 'e.id')
            ->groupBy('e.id', 'e.classe_id')
            ->select('e.classe_id')
            ->when(! $annuel, fn ($q) => $q->leftJoin('esbtp_matieres as m', 'm.id', '=', 'e.matiere_id')
                ->groupBy('e.matiere_id', 'm.name')->addSelect('e.matiere_id', 'm.name'))
            ->selectRaw('COUNT(n.evaluation_id) AS saisies, SUM(CASE WHEN n.is_absent = 1 THEN 1 ELSE 0 END) AS absences')
            ->selectRaw("SUM(CASE WHEN $valid THEN $score ELSE 0 END) AS somme");
        $bands = [
            "$points < 8 * $scale",
            "$points >= 8 * $scale AND $points < 10 * $scale",
            "$points >= 10 * $scale AND $points < 14 * $scale",
            "$points >= 14 * $scale",
        ];
        foreach ($bands as $i => $range) {
            $query->selectRaw("SUM(CASE WHEN $valid AND $range THEN 1 ELSE 0 END) AS t$i");
        }

        $rows = $query->get();
        $ids = $rows->pluck('classe_id');
        if ($annuel) {
            // Conserver également les classes inscrites sans évaluation.
            $ids = $ids->merge($effectifs->keys()->filter());
        }
        $ids = $ids->unique();
        $names = ESBTPClasse::whereIn('id', $ids)->pluck('name', 'id');
        $all = self::emptyStats();
        $classes = $subjects = [];
        foreach ($ids as $id) {
            $classes[$id] = [
                'classe_id' => $id,
                'classe' => $names->get($id) ?? 'Classe archivée #'.$id,
                'inscriptions' => (int) $effectifs->get($id, 0),
            ] + self::emptyStats();
        }
        foreach ($rows as $row) {
            $id = $row->classe_id;
            $size = $classes[$id]['inscriptions'];
            if (! $annuel) {
                $key = $id.':'.$row->matiere_id;
                $subjects[$key] ??= [
                    'classe_id' => $id, 'classe' => $classes[$id]['classe'], 'inscriptions' => $size,
                    'matiere' => $row->name ?? 'Matière #'.$row->matiere_id,
                ] + self::emptyStats();
                self::add($subjects[$key], $row, $size);
            }
            self::add($all, $row, $size);
            self::add($classes[$id], $row, $size);
        }

        return [
            'stats' => self::finish($all),
            'detail' => self::ordered($classes),
            'matieres' => self::ordered($subjects),
            'evaluations' => $all['evaluations'],
            'notes_manquantes' => $all['vides'],
        ];
    }

    private static function add(array &$stats, object $row, int $size): void
    {
        $stats['evaluations']++;
        $stats['vides'] += (int) ($row->saisies == 0);
        // Repère indicatif, sans présumer des dispenses ni des groupes optionnels.
        $stats['partielles'] += (int) ($row->saisies > 0 && $row->saisies < $size);
        $stats['absences'] += $row->absences;
        $stats['somme'] += $row->somme;
        $count = 0;
        foreach (range(0, 3) as $i) {
            $count += $row->{'t'.$i};
            $stats['tranches'][$i] += $row->{'t'.$i};
        }
        $stats['notes'] += $count;
        $stats['hors_bareme'] += $row->saisies - $row->absences - $count;
    }

    private static function finish(array $stats): array
    {
        $stats['moyenne'] = $stats['notes'] ? round($stats['somme'] / $stats['notes'], 2) : null;
        unset($stats['somme']);

        return $stats;
    }

    private static function ordered(array $groups): array
    {
        usort($groups, static fn ($a, $b) => strnatcasecmp($a['classe'], $b['classe'])
            ?: strnatcasecmp($a['matiere'] ?? '', $b['matiere'] ?? ''));

        return array_map(self::finish(...), $groups);
    }
}
