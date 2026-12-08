<?php

namespace App\Services\Paiements;

use App\Models\Setting;
use App\Models\SettingsBackup;
use App\Support\ReceiptPrintProfile;
use App\Support\ReceiptPrintSettings;
use App\Support\ReceiptTemplate;
use Illuminate\Support\Facades\DB;

final class SaveReceiptPrintSettings
{
    public function __construct(
        private ReceiptPdf $renderer,
        private ReceiptSample $sample,
        private DocumentRecuPaiement $document,
    ) {
    }

    public function save(ReceiptTemplate $template, array $values, int $userId): int
    {
        // Un profil entier est testé : pas de combinaison partielle non rendue.
        abort_if(array_diff_key(ReceiptPrintSettings::fields($template), $values) !== [], 422, 'Transmettez tous les réglages du reçu.');
        $resultat = $this->renderer->composer($this->sample->donnees($this->document->parametresDocument()), $values, $template);
        $adaptation = $resultat['adaptation'];
        unset($resultat);
        DB::transaction(function () use ($template, $values, $userId) {
            $profile = Setting::query()->where('key', ReceiptPrintSettings::PROFILE)->lockForUpdate()->first();
            // Relu sous verrou : les préférences de l'autre modèle sont conservées.
            $actuel = $profile?->is_active ? ReceiptPrintProfile::decode($profile->value) : null;
            $nouveau = ($actuel ?? ReceiptPrintProfile::defaut())->avec($template, $values);
            if ($actuel?->json() === $nouveau->json()) {
                return;
            }

            SettingsBackup::create([
                'backup_name' => 'Avant réglages du reçu - '.now()->format('Y-m-d H:i:s'),
                'description' => 'Sauvegarde avant modification du reçu',
                'settings_data' => Setting::all()->toArray(),
                'backup_type' => 'automatic',
                'backup_date' => now(),
                'created_by' => $userId,
            ]);
            Setting::updateOrCreate(['key' => ReceiptPrintSettings::PROFILE], [
                'value' => $nouveau->json(),
                'default_value' => ReceiptPrintProfile::defaut()->json(),
                'type' => 'json',
                'group' => 'comptabilite',
                'category' => 'comptabilite',
                'description' => 'Profil complet du reçu A4 (écran dédié)',
                'is_active' => true,
                'is_required' => false,
                'updated_by' => $userId,
            ]);
        });

        return $adaptation;
    }
}
