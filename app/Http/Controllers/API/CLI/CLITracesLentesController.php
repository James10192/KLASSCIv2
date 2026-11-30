<?php

namespace App\Http\Controllers\API\CLI;

use App\Domain\Exploitation\TracesLentes\AgregatDesTraces;
use App\Domain\Exploitation\TracesLentes\EnregistreurDeTraces;
use App\Domain\Exploitation\TracesLentes\SeuilsDesTraces;
use App\Http\Controllers\API\BaseApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * GET /api/cli/traces/lentes — les actions lentes de l'école, agrégées.
 * Lecture seule. Voir docs/api/CLI_TRACES_LENTES.md.
 */
class CLITracesLentesController extends BaseApiController
{
    /** En mode incident, aucune lecture métier pour habiller le rapport. */
    protected function getBaseMeta(): array
    {
        if (! config('performance.file_mode', false)) {
            return parent::getBaseMeta();
        }

        return $this->getStaticMeta() + [
            'annee_universitaire_courante' => null,
            'user_context' => null,
            'metadonnees_metier_omises' => true,
        ];
    }

    public function index(Request $request, AgregatDesTraces $agregat, SeuilsDesTraces $seuils): JsonResponse
    {
        // Sanctum attribue toutes les abilities au TransientToken d'une
        // session web. Ce rapport technique est réservé aux vrais jetons CLI.
        $user = $request->user();
        if (! ($user?->currentAccessToken() instanceof PersonalAccessToken) || ! $user->tokenCan('cli:read')) {
            return response()->json(['success' => false, 'message' => 'Token missing cli:read ability'], 403)
                ->header('Cache-Control', 'private, no-store');
        }

        $v = $request->validate([
            'jours' => ['nullable', 'integer', 'min:1', 'max:30'],
            'heures' => ['nullable', 'integer', 'min:1', 'max:168', 'prohibits:jours,depuis,jusqua'],
            'depuis' => ['nullable', 'date'],
            'jusqua' => ['nullable', 'date', 'after_or_equal:depuis'],
            'type' => ['nullable', 'in:'.implode(',', [EnregistreurDeTraces::REQUETE, EnregistreurDeTraces::TRAVAIL, EnregistreurDeTraces::COMMANDE])],
            'nom' => ['nullable', 'string', 'max:191'],
            'limite' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $jusqua = isset($v['jusqua']) ? Carbon::parse($v['jusqua'])->endOfDay() : now();
        $depuis = isset($v['heures'])
            ? $jusqua->copy()->subHours((int) $v['heures'])
            : (isset($v['depuis']) ? Carbon::parse($v['depuis'])->startOfDay() : $jusqua->copy()->subDays((int) ($v['jours'] ?? 7)));

        $fichier = (bool) config('performance.file_mode', false);
        $resultat = $fichier
            ? app(\App\Domain\Exploitation\TracesLentes\JournalDiagnostic::class)->rapport($depuis->timestamp, $jusqua->timestamp, $v['type'] ?? null, $v['nom'] ?? null, (int) ($v['limite'] ?? 20))
            : $agregat->calculer($depuis, $jusqua, $v['type'] ?? null, $v['nom'] ?? null, (int) ($v['limite'] ?? 20));

        return $this->successResponse([
            'periode' => ['depuis' => $depuis->toIso8601String(), 'jusqua' => $jusqua->toIso8601String()],
            'seuils' => $fichier
                ? \App\Domain\Exploitation\TracesLentes\DiagnosticFichier::seuils()
                : ['duree_ms' => $seuils->dureeMs(), 'requetes_sql' => $seuils->requetes()],
            'source' => $fichier ? 'fichier' : 'base',
            'actif' => EnregistreurDeTraces::actif(),
        ] + $resultat, count($resultat['actions']).' action(s) lente(s)')
            ->header('Cache-Control', 'private, no-store');
    }
}
