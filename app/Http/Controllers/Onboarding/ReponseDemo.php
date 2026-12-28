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
    public static function adapter(array $reponse, array $formulaire, string $question): array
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

        // Une ancienne proposition n'autorise pas à remplacer une sélection manuelle.
        $actuelle = $formulaire['staff'] ?? null;
        if (in_array($actuelle, ['Secrétaire', 'Enseignant', 'Comptable'], true)) {
            $demande = \Illuminate\Support\Str::ascii(mb_strtolower($question));
            $cible = match ($modifications['staff'] ?? null) {
                'Comptable' => 'compta',
                'Secrétaire' => 'secretai|secretar',
                'Enseignant' => 'enseign|profess|prof\b',
                default => null,
            };
            $lecture = preg_match('/\b(quel(?:le)? (fonction|role|choix|poste)|qu.est.ce qui est coche|qu.ai.je (choisi|coche)|que dois.je faire|quelle est la suite)\b/', $demande);
            $suggestionNonDemandee = isset($modifications['staff'])
                && (! $cible || ! preg_match('/\b('.$cible.')/', $demande));
            if ($suggestionNonDemandee || ($lecture && ! isset($modifications['staff']))) {
                return [
                    'texte' => 'La fonction cochée pour Camille est « '.$actuelle.' ». Si ce choix vous convient, cliquez sur « Simuler l’invitation ».',
                    'champs' => [],
                ];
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
