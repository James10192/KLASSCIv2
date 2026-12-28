<?php

namespace App\Http\Controllers\Onboarding;

final class ReponseDemo
{
    private static function lisible(mixed $texte): bool
    {
        return is_string($texte) && trim($texte) !== ''
            && ! preg_match('/^\s*(?:[\[{]|\x60\x60\x60)|"\s*(?:texte|champs)"\s*:/iu', $texte);
    }

    public static function decoder(string $brut): ?array
    {
        $json = preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/i', '', $brut);
        $reponse = json_decode($json, true);
        if (! self::lisible($reponse['texte'] ?? null) || ! is_array($reponse['champs'] ?? [])) {
            return null;
        }

        return ['texte' => trim($reponse['texte']), 'champs' => $reponse['champs'] ?? []];
    }

    /** Ne pas réinjecter les anciennes réponses JSON incomplètes dans les tours suivants. */
    public static function historique(array $messages): array
    {
        foreach ($messages as &$message) {
            if ($message['role'] === 'assistant' && ! self::lisible($message['texte'])) {
                $message['texte'] = 'Ma réponse a été interrompue. Vous pouvez me reposer la question.';
            }
        }

        return $messages;
    }
}
