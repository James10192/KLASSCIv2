<?php

namespace App\Services;

use App\Models\ESBTPNiveauEtude;
use App\Support\PorteDeRoute;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Préférence d'affichage uniquement. Ne jamais filtrer un historique ou accorder une permission ici. */
final class AcademicDisplay
{
    public const LABELS = [
        'actuel' => 'Affichage actuel',
        'bts' => 'BTS seul',
        'lmd' => 'LMD seul',
        'mixte' => 'BTS et LMD',
    ];

    private const TABLE = 'academic_display_preferences';

    private const UNAVAILABLE = 'Vérification indisponible. L’affichage reste inchangé. Réessayez dans quelques instants.';

    public function mode(): string
    {
        return $this->state()['mode'];
    }

    /** Une lecture pour tout le rendu, y compris les menus mobiles et les outils de Nanan. */
    public function state(): array
    {
        $attributes = request()->attributes;
        $key = $this->cacheKey();
        if (! $attributes->has($key)) {
            try {
                $row = DB::table(self::TABLE)->find(1);
                $state = $this->decode($row);
            } catch (QueryException $e) {
                report($e);
                $state = ['mode' => 'actuel', 'previous' => null, 'revision' => null, 'warning' => self::UNAVAILABLE];
            }
            $attributes->set($key, $state);
        }

        return $attributes->get($key);
    }

    private function cacheKey(): string
    {
        return self::TABLE.'.'.DB::getDefaultConnection().'.'.DB::connection()->getDatabaseName();
    }

    private function decode(?object $row): array
    {
        $invalid = $row && ! isset(self::LABELS[$row->mode]);
        if ($invalid) {
            Log::warning('Préférence de systèmes académiques illisible, affichage habituel conservé.');
        }

        return [
            'mode' => $invalid ? 'actuel' : ($row->mode ?? 'actuel'),
            'previous' => isset(self::LABELS[$row->previous_mode ?? '']) ? $row->previous_mode : null,
            'revision' => (int) ($row->revision ?? 0),
            'warning' => $invalid ? 'Le choix enregistré est illisible. L’affichage habituel est conservé.' : null,
        ];
    }

    public function allows(string $system): bool
    {
        $system = strtolower($system);

        return in_array($system, ['bts', 'lmd'], true)
            && in_array($this->mode(), ['actuel', 'mixte', $system], true);
    }

    /** Réservé aux sélecteurs de création. Les listes et les écrans d’édition gardent leurs archives. */
    public function limitLevels($query)
    {
        return match ($this->mode()) {
            'lmd' => $query->whereIn('type', ESBTPNiveauEtude::CYCLES_LMD),
            'bts' => $query->where(fn ($q) => $q->whereNotIn('type', ESBTPNiveauEtude::CYCLES_LMD)->orWhereNull('type')),
            default => $query,
        };
    }

    public function limitClasses($query)
    {
        return match ($this->mode()) {
            'lmd' => $query->where('systeme_academique', 'LMD'),
            'bts' => $query->where(fn ($q) => $q->where('systeme_academique', '!=', 'LMD')->orWhereNull('systeme_academique')),
            default => $query,
        };
    }

    public function allowsRoute(string $route): bool
    {
        if (str_starts_with($route, 'esbtp.lmd.') || str_starts_with($route, 'esbtp.diplomes.')) {
            return $this->allows('lmd');
        }
        if (in_array($route, ['esbtp.filieres.index', 'esbtp.matieres.index', 'esbtp.notes.index',
            'esbtp.resultats.index', 'esbtp.bulletins.index', 'esbtp.evaluations.create'], true)) {
            return $this->allows('bts');
        }

        return true;
    }

    /** Conserve les raccourcis historiques par défaut, vérifie chaque nouveau lien. */
    public function shortcuts(string $legacyRoute, string $label, string $lmdRoute, string $lmdLabel): array
    {
        if ($this->mode() === 'actuel') {
            return [$legacyRoute => $label];
        }

        $links = [];
        foreach ([$legacyRoute => $label, $lmdRoute => $lmdLabel] as $route => $title) {
            if ($this->allowsRoute($route) && PorteDeRoute::ouverte($route, auth()->user())) {
                $links[$route] = $title;
            }
        }

        return $links;
    }

    /** @return array<int, array{message:string, route:?string}> */
    public function preview(string $target): array
    {
        $state = $this->state();
        if ($state['revision'] === null) {
            return [['message' => self::UNAVAILABLE, 'route' => null]];
        }

        try {
            return $this->blockers($state['mode'], $target);
        } catch (QueryException $e) {
            report($e);

            return [['message' => self::UNAVAILABLE, 'route' => null]];
        }
    }

    private function blockers(string $current, string $target): array
    {
        if (! isset(self::LABELS[$target])) {
            throw ValidationException::withMessages(['mode' => 'Choisissez un affichage proposé.']);
        }
        if ($target === $current || in_array($target, ['actuel', 'mixte'], true)) {
            return [];
        }

        return app(AcademicDisplayChecks::class)->openOperations($target === 'bts' ? 'LMD' : 'BTS');
    }

    /** L’onboarding choisit directement. Les paramètres transmettent la révision vue dans l’aperçu. */
    public function setMode(string $mode, ?int $expectedRevision = null): void
    {
        try {
            DB::transaction(function () use ($mode, $expectedRevision) {
                DB::table(self::TABLE)->insertOrIgnore(['id' => 1, 'mode' => 'actuel', 'created_at' => now()]);
                $state = $this->decode(DB::table(self::TABLE)->lockForUpdate()->find(1));
                if ($expectedRevision !== null && $expectedRevision !== $state['revision']) {
                    throw ValidationException::withMessages(['mode' => 'L’affichage a changé depuis votre aperçu. Vérifiez le nouveau choix.']);
                }
                $issues = $this->blockers($state['mode'], $mode);
                if ($issues) {
                    throw ValidationException::withMessages(['mode' => array_column($issues, 'message')]);
                }
                if ($mode !== $state['mode'] || $state['warning']) {
                    DB::table(self::TABLE)->where('id', 1)->update([
                        'mode' => $mode, 'previous_mode' => $state['mode'],
                        'revision' => $state['revision'] + 1, 'updated_at' => now(), 'updated_by' => auth()->id(),
                    ]);
                }
            });
        } catch (QueryException $e) {
            report($e);
            throw ValidationException::withMessages(['mode' => self::UNAVAILABLE]);
        } finally {
            request()->attributes->remove($this->cacheKey());
        }
    }
}
