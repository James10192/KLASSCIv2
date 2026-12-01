<?php

namespace App\Services\Paiements;

use App\Models\Setting;
use App\Models\SettingsBackup;
use App\Support\ReceiptPrintSettings;
use Illuminate\Support\Facades\DB;

final class SaveReceiptPrintSettings
{
    public function __construct(
        private ReceiptPrintSettings $settings,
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
        DB::transaction(function () use ($values, $fields, $userId) {
            $current = $this->settings->read();
            $changes = array_filter($values, fn ($value, $key) => (float) $current[$key] !== (float) $value, ARRAY_FILTER_USE_BOTH);
            if ($changes === []) {
                return;
            }
            SettingsBackup::createManualBackup('Avant réglages du reçu - '.now()->format('Y-m-d H:i:s'), 'Sauvegarde avant modification du reçu', $userId);
            foreach ($changes as $key => $value) {
                $field = $fields[$key];
                Setting::updateOrCreate(['key' => ReceiptPrintSettings::PREFIX.$key], [
                    'value' => (string) $value, 'default_value' => (string) $field['default'],
                    'type' => 'float', 'group' => 'comptabilite', 'category' => 'comptabilite',
                    'description' => $field['label'].' ('.$field['unit'].')', 'is_required' => false,
                    'is_active' => true, 'updated_by' => $userId,
                    'validation_rules' => ['required', 'numeric', 'min:'.$field['min'], 'max:'.$field['max']],
                ]);
            }
        });
    }
}
