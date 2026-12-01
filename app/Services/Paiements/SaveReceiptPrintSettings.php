<?php

namespace App\Services\Paiements;

use App\Models\Setting;
use App\Models\SettingsBackup;
use App\Support\ReceiptPrintSettings;
use Illuminate\Support\Facades\DB;

final class SaveReceiptPrintSettings
{
    public function __construct(
        private ReceiptPdf $renderer,
        private ReceiptSample $sample,
        private DocumentRecuPaiement $document,
    ) {
    }

    public function save(array $values, int $userId): void
    {
        // Un profil entier est testé : pas de combinaison partielle non rendue.
        $fields = ReceiptPrintSettings::fields();
        abort_if(array_diff_key($fields, $values) !== [], 422, 'Transmettez tous les réglages du reçu.');
        $pdf = $this->renderer->render($this->sample->donnees($this->document->parametresDocument()), $values);
        abort_if($this->renderer->pages($pdf) !== 1, 422, 'Le reçu de démonstration dépasse une page A4. Réduisez les polices ou espacements.');
        DB::transaction(function () use ($values, $userId) {
            $profile = Setting::query()->where('key', ReceiptPrintSettings::PROFILE)->lockForUpdate()->first();
            if ($profile?->is_active && ReceiptPrintSettings::decode($profile->value) === array_map('floatval', $values)) {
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
                'value' => json_encode($values, JSON_THROW_ON_ERROR),
                'default_value' => json_encode(ReceiptPrintSettings::defaults(), JSON_THROW_ON_ERROR),
                'type' => 'json',
                'group' => 'comptabilite',
                'category' => 'comptabilite',
                'description' => 'Profil complet du reçu A4 (écran dédié)',
                'is_active' => true,
                'is_required' => false,
                'updated_by' => $userId,
            ]);
        });
    }
}
