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

    /** Seule l'interface sait si une proposition reste applicable au moment de l'affichage. */
    public static function adapter(array $reponse, array $formulaire): array
    {
        $modifications = [];
        foreach ($reponse['champs'] as $cle => $valeur) {
            if (! array_key_exists($cle, $formulaire) || $cle === 'specialisation'
                || (! is_string($valeur) && ! is_numeric($valeur))) {
                continue;
            }
            $valeur = trim((string) $valeur);
            if ($valeur !== '' && $valeur !== trim((string) $formulaire[$cle])) {
                $modifications[$cle] = $valeur;
            }
        }

        // La sélection n'est effective qu'après le clic sur la proposition.
        if (isset($modifications['staff'])) {
            $fonction = $modifications['staff'];
            if (in_array($fonction, ['Secrétaire', 'Enseignant', 'Comptable'], true)) {
                return [
                    'texte' => 'Je propose la fonction « '.$fonction.' » pour Camille Exemple. Le formulaire reste inchangé jusqu’à votre confirmation.',
                    'champs' => ['staff' => $fonction],
                ];
            }

            return ['texte' => 'Choisissez une fonction disponible pour Camille Exemple parmi Secrétaire, Enseignant ou Comptable.', 'champs' => []];
        }

        $phrases = preg_split('/(?<=[.!?])\s+|\R+/u', $reponse['texte']);
        $texte = trim(implode(' ', array_filter($phrases, fn ($phrase) => ! preg_match('/pr[ée][ -]?rempl/iu', $phrase))));
        if ($texte === '') {
            $texte = match (true) {
                (bool) $modifications => 'Voici les changements proposés. Vérifiez-les avant de les appliquer.',
                ! empty($formulaire['staff']) => 'La fonction '.$formulaire['staff'].' est déjà sélectionnée. Vous pouvez choisir « Simuler l’invitation ».',
                ! empty($formulaire['mode']) => 'Le mode est déjà sélectionné. Vous pouvez continuer.',
                default => 'Aucun changement proposé. Vérifiez les informations du formulaire.',
            };
        }

        return ['texte' => $texte, 'champs' => $modifications];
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
