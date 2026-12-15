<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class AuditerChronologieAcademique extends Command
{
    protected $signature = 'klassci:audit-chronologie {--summary} {--format=text} {--severity=}';
    protected $description = 'Contrôle en lecture seule de la chronologie de l’établissement connecté';

    private const ACTIONS = [
        'courante_absente' => ['high', 'Faire confirmer l’année de travail.'],
        'courantes_multiples' => ['critical', 'Faire désigner une seule année de travail.'],
        'dates_invalides' => ['critical', 'Contrôler les dates dans le calendrier de l’établissement.'],
        'annees_doubles' => ['critical', 'Comparer les périodes, libellés et rattachements.'],
        'chevauchement' => ['warning', 'Vérifier si la transition est volontaire.'],
        'active_historique' => ['warning', 'Vérifier la clôture administrative.'],
        'workflow_incomplet' => ['high', 'Contrôler les justificatifs de validation historique.'],
        'rattachement' => ['critical', 'Comparer classe, année, niveau et filière au dossier.'],
        'conflit' => ['critical', 'Vérifier les inscriptions vivantes et les transferts.'],
        'parcours_multiple' => ['warning', 'Vérifier une éventuelle spécialisation ou mutation.'],
    ];

    public function handle(): int
    {
        $format = $this->option('format');
        $severity = $this->option('severity');
        if (! in_array($format, ['text', 'json'], true)
            || ! in_array($severity, [null, 'critical', 'high', 'warning'], true)) {
            $this->error('Formats admis text/json, gravités critical/high/warning.');
            return self::INVALID;
        }

        $counts = [];
        $emit = function (string $code, string $source, string $ids) use (&$counts, $severity, $format) {
            [$level, $action] = self::ACTIONS[$code];
            if ($severity !== null && $level !== $severity) {
                return;
            }
            $counts[$code] = ($counts[$code] ?? 0) + 1;
            if (! $this->option('summary')) {
                $this->line($format === 'json'
                    ? json_encode(compact('code', 'level', 'source', 'ids', 'action'), JSON_THROW_ON_ERROR)
                    : "$level $code $source #$ids — $action");
            }
        };

        $years = DB::table('esbtp_annee_universitaires')->whereNull('deleted_at')
            ->get(['id', 'name', 'start_date', 'end_date', 'is_current'])->keyBy('id');
        $reference = self::calendar($years->all(), $emit);

        DB::table('esbtp_inscriptions as i')
            ->leftJoin('esbtp_classes as c', 'c.id', '=', 'i.classe_id')
            ->whereNull('i.deleted_at')
            ->select(['i.id', 'i.annee_universitaire_id as year_id', 'i.status', 'i.workflow_step',
                'i.niveau_id', 'i.filiere_id', 'c.id as class_id', 'c.deleted_at as removed',
                'c.annee_universitaire_id as class_year', 'c.niveau_etude_id as class_level',
                'c.filiere_id as class_field'])
            ->chunkById(500, function ($rows) use ($years, $reference, $emit) {
                foreach ($rows as $row) {
                    $year = $years->get($row->year_id);
                    foreach (self::diagnose($row, $year, $reference) as $code) {
                        $emit($code, 'inscription', (string) $row->id);
                    }
                }
            }, 'i.id', 'id');

        DB::table('esbtp_inscriptions')->whereNull('deleted_at')
            ->whereIn('status', ['active', 'en_attente', 'terminée'])
            ->whereNotNull('etudiant_id')->whereNotNull('annee_universitaire_id')
            ->groupBy('etudiant_id', 'annee_universitaire_id')->havingRaw('COUNT(*) > 1')
            ->selectRaw('MIN(id) as exemple, SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as vivantes',
                ['active', 'en_attente'])
            ->cursor()->each(function ($group) use ($emit) {
                $emit($group->vivantes > 1 ? 'conflit' : 'parcours_multiple', 'inscription_repere', (string) $group->exemple);
            });

        $summary = [];
        foreach ($counts as $code => $count) {
            [$level, $action] = self::ACTIONS[$code];
            $summary[] = compact('level', 'code', 'count', 'action');
        }
        if ($format === 'json') {
            $this->line(json_encode(compact('summary'), JSON_THROW_ON_ERROR));
        } else {
            $this->table(['Gravité', 'Code', 'Nombre', 'Action'], $summary);
        }

        return self::SUCCESS;
    }

    public static function calendar(array $years, callable $emit): ?string
    {
        $current = [];
        $valid = [];
        $names = [];
        foreach ($years as $year) {
            if ($year->is_current) {
                $current[] = $year->id;
            }
            $name = trim((string) $year->name);
            if ($name !== '' && isset($names[$name])) {
                $emit('annees_doubles', 'annees', $names[$name].','.$year->id);
            }
            $names[$name] = $year->id;
            if (! self::valid($year)) {
                $emit('dates_invalides', 'annee', (string) $year->id);
                continue;
            }
            foreach ($valid as $other) {
                if ($other->start_date === $year->start_date && $other->end_date === $year->end_date) {
                    if ($name === '' || trim((string) $other->name) !== $name) {
                        $emit('annees_doubles', 'annees', $other->id.','.$year->id);
                    }
                } elseif ($other->start_date <= $year->end_date && $year->start_date <= $other->end_date) {
                    $emit('chevauchement', 'annees', $other->id.','.$year->id);
                }
            }
            $valid[$year->id] = $year;
        }
        if (count($current) !== 1) {
            $emit($current ? 'courantes_multiples' : 'courante_absente', 'annees', implode(',', $current));
            return null;
        }

        return $valid[$current[0]]->start_date ?? null;
    }

    private static function valid(object $year): bool
    {
        foreach ([$year->start_date, $year->end_date] as $date) {
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', (string) $date, $parts)
                || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                return false;
            }
        }

        return $year->start_date < $year->end_date;
    }

    public static function diagnose(object $row, ?object $year, ?string $reference): array
    {
        $codes = [];
        if (! $year || ! $row->class_id || $row->removed
            || ($row->class_year !== null && $row->class_year != $year->id)
            || $row->class_level != $row->niveau_id || $row->class_field != $row->filiere_id) {
            $codes[] = 'rattachement';
        }
        if ($reference && $row->status === 'active' && $year && self::valid($year)
            && $year->start_date < $reference) {
            $codes[] = 'active_historique';
        }
        if ($row->status === 'terminée' && $row->workflow_step !== 'etudiant_cree') {
            $codes[] = 'workflow_incomplet';
        }

        return $codes;
    }
}
