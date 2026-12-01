<?php

namespace App\Support;

use App\Models\Setting;

class ReceiptPrintSettings
{
    public const PREFIX = 'receipt_print_';

    public const PROFILE = self::PREFIX.'profile';

    public static function fields(): array
    {
        return [
            'font_school' => ['label' => 'Nom établissement', 'default' => 10, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_contact' => ['label' => 'Coordonnées établissement', 'default' => 7, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_title' => ['label' => 'Titre', 'default' => 11, 'min' => 9, 'max' => 18, 'step' => 0.5, 'unit' => 'pt'],
            'font_year' => ['label' => 'Année scolaire', 'default' => 8, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_copy' => ['label' => 'Libellé exemplaire', 'default' => 7.5, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_number' => ['label' => 'Numéro de reçu', 'default' => 12, 'min' => 9, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_label' => ['label' => 'Libellés des champs', 'default' => 7, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_student' => ['label' => 'Nom étudiant', 'default' => 8.5, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_matricule' => ['label' => 'Matricule', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_filiere' => ['label' => 'Filière', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_niveau' => ['label' => 'Niveau', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_date' => ['label' => 'Date de paiement', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_timestamp' => ['label' => 'Horodatages', 'default' => 7, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_affectation' => ['label' => 'Affectation', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_mode' => ['label' => 'Mode de paiement', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_status' => ['label' => 'Statut', 'default' => 7.5, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_category' => ['label' => 'Ventilation des frais', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_reglement' => ['label' => 'Règlement', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_tranche' => ['label' => 'Tranche', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_reference' => ['label' => 'Référence', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_amount_label' => ['label' => 'Libellé montant', 'default' => 8, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_amount' => ['label' => 'Montant principal', 'default' => 12, 'min' => 10, 'max' => 18, 'step' => 0.5, 'unit' => 'pt'],
            'font_currency' => ['label' => 'Devise', 'default' => 8, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_words' => ['label' => 'Montant en lettres', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_fee' => ['label' => 'État des frais', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_check' => ['label' => 'Cases des frais', 'default' => 8, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_fee_note' => ['label' => 'Annotations frais', 'default' => 7, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_total_label' => ['label' => 'Libellés des soldes', 'default' => 7, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_total' => ['label' => 'Déjà versé', 'default' => 11, 'min' => 9, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_balance' => ['label' => 'Reste à payer', 'default' => 11, 'min' => 9, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_history_label' => ['label' => 'Titre historique', 'default' => 7, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_history' => ['label' => 'Historique des versements', 'default' => 7, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_cashier_label' => ['label' => 'Libellé encaisseur', 'default' => 7, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_cashier' => ['label' => 'Encaisseur', 'default' => 8.5, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_signature_title' => ['label' => 'Intitulés signatures', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_signature' => ['label' => 'Nom/date signature', 'default' => 8, 'min' => 8, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_notice' => ['label' => 'Mention légale', 'default' => 7, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_footer' => ['label' => 'Pied de page', 'default' => 7, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'font_cut' => ['label' => 'Ligne de découpe', 'default' => 7, 'min' => 7, 'max' => 14, 'step' => 0.5, 'unit' => 'pt'],
            'margin_top' => ['label' => 'Marge haute', 'default' => 4, 'min' => 3, 'max' => 12, 'step' => 0.5, 'unit' => 'mm'],
            'margin_bottom' => ['label' => 'Marge basse', 'default' => 4, 'min' => 3, 'max' => 12, 'step' => 0.5, 'unit' => 'mm'],
            'margin_left' => ['label' => 'Marge gauche', 'default' => 5, 'min' => 3, 'max' => 12, 'step' => 0.5, 'unit' => 'mm'],
            'margin_right' => ['label' => 'Marge droite', 'default' => 5, 'min' => 3, 'max' => 12, 'step' => 0.5, 'unit' => 'mm'],
            'logo_height' => ['label' => 'Hauteur logo', 'default' => 8, 'min' => 5, 'max' => 18, 'step' => 0.5, 'unit' => 'mm'],
            'logo_width' => ['label' => 'Largeur logo', 'default' => 24, 'min' => 12, 'max' => 36, 'step' => 1, 'unit' => 'mm'],
            'padding' => ['label' => 'Espacement vertical des cellules', 'default' => 0.25, 'min' => 0.2, 'max' => 1.5, 'step' => 0.05, 'unit' => 'mm'],
            'gap' => ['label' => 'Espacement entre sections', 'default' => 0.25, 'min' => 0.2, 'max' => 1.5, 'step' => 0.05, 'unit' => 'mm'],
            'line_height' => ['label' => 'Interligne', 'default' => 1, 'min' => 1, 'max' => 1.25, 'step' => 0.05, 'unit' => '×'],
            'signature_space' => ['label' => 'Réserve signature / cachet', 'default' => 15, 'min' => 15, 'max' => 25, 'step' => 0.5, 'unit' => 'mm'],
            'watermark_opacity' => ['label' => 'Opacité filigrane (0 = désactivé)', 'default' => 3, 'min' => 0, 'max' => 10, 'step' => 1, 'unit' => '%'],
            'watermark_size' => ['label' => 'Largeur filigrane', 'default' => 48, 'min' => 20, 'max' => 65, 'step' => 1, 'unit' => '%'],
            'fee_columns' => ['label' => 'Colonnes des frais', 'default' => 3, 'min' => 2, 'max' => 3, 'step' => 1, 'unit' => ''],
            'cut_height' => ['label' => 'Hauteur ligne de découpe', 'default' => 3.5, 'min' => 3, 'max' => 7, 'step' => 0.5, 'unit' => 'mm'],
        ];
    }

    public static function defaults(): array
    {
        return array_map(fn ($field) => $field['default'], self::fields());
    }

    /** Un profil entier stocké sous une seule clé, propre à la base de l'école. */
    public function read(): array
    {
        $raw = Setting::query()->active()->where('key', self::PROFILE)->value('value');
        if ($raw === null) {
            return self::defaults();
        }
        $values = self::decode($raw);
        if ($values === null) {
            \Illuminate\Support\Facades\Log::warning('Profil reçu A4 invalide : profil par défaut utilisé.');
            return self::defaults();
        }

        return $values;
    }

    /** Valide aussi les profils issus d'une sauvegarde ou d'un import. */
    public static function decode(mixed $raw): ?array
    {
        $values = is_string($raw) ? json_decode($raw, true) : null;
        $fields = self::fields();
        if (! is_array($values) || array_diff_key($fields, $values) || array_diff_key($values, $fields)) {
            return null;
        }
        foreach ($fields as $key => $field) {
            if (! self::validNumber($values[$key], $field)) {
                return null;
            }
        }

        return array_map(fn ($value) => (float) $value, $values);
    }

    private static function validNumber(mixed $value, array $field): bool
    {
        return is_numeric($value) && is_finite((float) $value)
            && (float) $value >= $field['min'] && (float) $value <= $field['max']
            && abs(((float) $value - $field['min']) / $field['step'] - round(((float) $value - $field['min']) / $field['step'])) < 0.00001;
    }

    /** Validate only the submitted receipt keys; no writes during preview. */
    public static function overrides(array $input): array
    {
        $values = [];
        $errors = [];
        foreach (self::fields() as $key => $field) {
            $name = 'setting_'.self::PREFIX.$key;
            if (! array_key_exists($name, $input)) {
                continue;
            }
            if (! self::validNumber($input[$name], $field)) {
                $errors[$name] = 'Valeur invalide pour '.$field['label'].' ('.$field['min'].'–'.$field['max'].' '.$field['unit'].').';
            } else {
                $values[$key] = (float) $input[$name];
            }
        }
        if ($errors !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        return $values;
    }

    /** Compact spacing first, then a bounded legible preset; never clip content. */
    public static function compact(array $values): array
    {
        return array_replace($values, [
            'margin_top' => min($values['margin_top'], 5),
            'margin_bottom' => min($values['margin_bottom'], 5),
            'margin_left' => min($values['margin_left'], 5),
            'margin_right' => min($values['margin_right'], 5),
            'padding' => 0.2, 'gap' => 0.2, 'line_height' => 1,
            'logo_height' => min($values['logo_height'], 8), 'cut_height' => 3,
        ]);
    }
    /** Intermédiaire : conserve la hiérarchie des tailles choisies, avant le dernier repli. */
    public static function equilibre(array $values): array
    {
        $values = self::compact($values);
        foreach (self::fields() as $key => $field) {
            if (str_starts_with($key, 'font_')) {
                $values[$key] = max($field['min'], floor(($field['min'] + 0.6 * ($values[$key] - $field['min'])) * 2) / 2);
            }
        }

        return $values;
    }

    public static function minimumLisible(array $values): array
    {
        $values = self::compact($values);
        foreach (self::fields() as $key => $field) {
            if (str_starts_with($key, 'font_')) {
                $values[$key] = $field['min'];
            }
        }
        return array_replace($values, ['signature_space' => 15, 'fee_columns' => 3]);
    }
}
