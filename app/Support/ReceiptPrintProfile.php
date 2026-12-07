<?php

namespace App\Support;

/** Modèle actif de l'école et préférences de chaque modèle, stockés sous une seule clé. */
final class ReceiptPrintProfile
{
    private const VERSION = 2;

    /** @param array<string, array<string, float>> $values par modèle */
    private function __construct(public readonly ReceiptTemplate $active, private readonly array $values)
    {
    }

    public static function defaut(): self
    {
        $values = [];
        foreach (ReceiptTemplate::cases() as $template) {
            $values[$template->value] = array_map('floatval', ReceiptPrintSettings::defaults($template));
        }

        return new self(ReceiptTemplate::Modern, $values);
    }

    /** Lit aussi l'ancien format à plat, qui ne connaissait que le modèle moderne. */
    public static function decode(mixed $raw): ?self
    {
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($data)) {
            return null;
        }
        if (! array_key_exists('version', $data)) {
            $modern = ReceiptPrintSettings::valider($data, ReceiptTemplate::Modern);

            return $modern === null ? null : self::defaut()->avec(ReceiptTemplate::Modern, $modern);
        }

        $active = is_string($data['active_template'] ?? null) ? ReceiptTemplate::tryFrom($data['active_template']) : null;
        $profiles = $data['profiles'] ?? null;
        if ($data['version'] !== self::VERSION || $active === null || ! is_array($profiles)
            || count($data) !== 3 || count($profiles) !== count(ReceiptTemplate::cases())) {
            return null;
        }
        $values = [];
        foreach (ReceiptTemplate::cases() as $template) {
            $values[$template->value] = ReceiptPrintSettings::valider($profiles[$template->value] ?? null, $template);
            if ($values[$template->value] === null) {
                return null;
            }
        }

        return new self($active, $values);
    }

    /** Active un modèle avec ses préférences ; celles de l'autre modèle ne bougent pas. */
    public function avec(ReceiptTemplate $template, array $values): self
    {
        return new self($template, array_replace($this->values, [$template->value => array_map('floatval', $values)]));
    }

    /** @return array<string, float> */
    public function valeurs(?ReceiptTemplate $template = null): array
    {
        return $this->values[($template ?? $this->active)->value];
    }

    public function json(): string
    {
        return json_encode([
            'version' => self::VERSION,
            'active_template' => $this->active->value,
            'profiles' => $this->values,
        ], JSON_THROW_ON_ERROR);
    }
}
