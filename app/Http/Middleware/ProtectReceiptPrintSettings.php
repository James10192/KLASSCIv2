<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use App\Models\SettingsBackup;
use App\Support\ReceiptPrintProfile;
use App\Support\ReceiptPrintSettings;
use Closure;
use Illuminate\Http\Request;

final class ProtectReceiptPrintSettings
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->routeIs('esbtp.settings.import', 'esbtp.settings.restore')) {
            $this->verifierSauvegarde($request);
        } elseif ($request->routeIs('esbtp.settings.reset', 'esbtp.settings.destroy', 'esbtp.settings.backup.delete')) {
            $key = Setting::query()->whereKey($request->route('id'))->value('key');
            abort_if($this->estProfil($key), 422, 'Utilisez le profil par défaut de l’écran reçu A4.');
        } else {
            $keys = array_keys($request->all());
            if (is_string($request->input('key'))) {
                $keys[] = $request->input('key');
            }
            foreach ($keys as $key) {
                abort_if($this->estProfil(str_replace('setting_', '', mb_strtolower(trim((string) $key)))), 422, 'Utilisez les réglages dédiés du reçu A4.');
            }
        }

        return $next($request);
    }

    private function verifierSauvegarde(Request $request): void
    {
        $restore = $request->routeIs('esbtp.settings.restore');
        if ($restore) {
            $rows = SettingsBackup::findOrFail($request->route('id'))->settings_data;
        } else {
            $file = $request->file('settings_file');
            $rows = $file && $file->isValid() ? (json_decode(file_get_contents($file->path()), true)['settings'] ?? []) : [];
        }
        $profils = collect(is_array($rows) ? $rows : [])->filter(fn ($row) => is_array($row) && $this->estProfil($row['key'] ?? null));
        if ($profils->isNotEmpty() || ($restore && Setting::where('key', ReceiptPrintSettings::PROFILE)->exists())) {
            abort_unless($request->user()->can('settings.pdf.manage'), 403);
        }
        foreach ($profils as $row) {
            abort_unless(mb_strtolower(trim($row['key'])) === ReceiptPrintSettings::PROFILE
                && ReceiptPrintProfile::decode($row['value'] ?? null) !== null
                && ($row['type'] ?? null) === 'json', 422, 'Profil reçu A4 invalide dans la sauvegarde.');
        }
        abort_if($profils->count() > 1, 422, 'Plusieurs profils de reçu dans la sauvegarde.');
    }

    private function estProfil(mixed $key): bool
    {
        return is_string($key) && str_starts_with(mb_strtolower(trim($key)), ReceiptPrintSettings::PREFIX);
    }
}
