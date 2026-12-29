<?php

namespace App\Http\Controllers\Onboarding;

final class ReponseDemo
{
    private const LIBELLES = [
        'annee' => 'année', 'debut' => 'date de début', 'fin' => 'date de fin',
        'filiere' => 'filière', 'code_filiere' => 'code de la filière',
        'domaine' => 'domaine', 'code_domaine' => 'code du domaine',
        'mention' => 'mention', 'code_mention' => 'code de la mention',
        'parcours' => 'parcours', 'code_parcours' => 'code du parcours',
        'classe' => 'classe', 'code_classe' => 'code de la classe',
        'niveau' => 'niveau', 'places' => 'nombre de places', 'mode' => 'mode', 'staff' => 'fonction',
    ];

    private static function lectureSeule(string $demande): bool
    {
        if (preg_match('/\b(sans (?:rien )?(?:modifier|changer|remplir|pre[ -]?remplir)|ne (?:modifie|remplis|pre[ -]?remplis|change) (?:pas|rien))\b/', $demande)) {
            return true;
        }
        // Distinguer une demande polie (« peux-tu remplir ? ») d'une relecture.
        if (preg_match('/(?:^|[.!,:] *|\b(?:peux.tu|pouvez.vous|merci de|voudrais|veux|pourrais.tu) )\s*(?:pre[ -]?rempli(?:r|s|ssez)|rempli(?:r|s|ssez)|renseigne[rz]?|ajoute[rz]?|propose[rz]?|modifie[rz]?|change[rz]?|mets|mettre|cree[rz]?|choisis|selectionne[rz]?|configure[rz]?)\b/', $demande)) {
            return false;
        }

        return (bool) preg_match('/\?|\b(?:quels?|quelles?|comment|combien|pourquoi|ou en|est.ce|relis|lis|recapitule|resume|bilan|verifie|affiche|donne.moi le bilan|explique|guide.moi|rappelle|confirme|montre|dis.moi|que reste|que dois)\b/', $demande);
    }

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
        $demande = \Illuminate\Support\Str::ascii(mb_strtolower($question));
        $lectureSeule = self::lectureSeule($demande);
        $modifications = [];
        foreach ($reponse['champs'] as $cle => $valeur) {
            if (! array_key_exists($cle, $formulaire) || ! isset(self::LIBELLES[$cle])
                || (! is_string($valeur) && ! is_numeric($valeur))) {
                continue;
            }
            $valeur = trim((string) $valeur);
            $nom = \Illuminate\Support\Str::ascii(mb_strtolower(trim($valeur, " []{}<>\x60")));
            $identifiant = preg_replace('/[ -]+/', '_', $nom);
            if ($identifiant === $cle || (str_starts_with($identifiant, 'code_') && isset(self::LIBELLES[$identifiant]))
                || isset(self::LIBELLES[$valeur]) || $nom === 'code'
                || in_array(mb_strtolower($valeur), self::LIBELLES, true)
                || preg_match('/^(?:null|undefined|aucun|a (?:completer|renseigner|definir)|vide|\.\.\.|-)$/', $nom)
                || (in_array($cle, ['debut', 'fin'], true) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur))
                || ($cle === 'places' && ! filter_var($valeur, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]))
                || ($lectureSeule && $cle !== 'staff')) {
                continue;
            }
            if ($valeur !== '' && $valeur !== trim((string) $formulaire[$cle])) {
                $modifications[$cle] = $valeur;
            }
        }

        // Une ancienne proposition n'autorise pas à remplacer une sélection manuelle.
        $actuelle = $formulaire['staff'] ?? null;
        if (in_array($actuelle, ['Secrétaire', 'Enseignant', 'Comptable'], true)) {
            $cible = match ($modifications['staff'] ?? null) {
                'Comptable' => 'compta',
                'Secrétaire' => 'secretai|secretar',
                'Enseignant' => 'enseign|profess|prof\b',
                default => null,
            };
            $lecture = preg_match('/\b(quel(?:le)? (fonction|role|choix|poste)|qu.est.ce qui est coche|qu.ai.je (choisi|coche)|que dois.je faire|quelle est la suite)\b/', $demande);
            $suggestionNonDemandee = isset($modifications['staff'])
                && (! $cible || ! preg_match('/\b('.$cible.')/', $demande));
            if ($suggestionNonDemandee || $lecture || ($lectureSeule && isset($modifications['staff']))) {
                return [
                    'texte' => 'La fonction cochée pour Camille est « '.$actuelle.' ». Si ce choix vous convient, cliquez sur « Simuler l’invitation ».',
                    'champs' => [],
                ];
            }
        }

        if ($lectureSeule) {
            $modifications = [];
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

        $reponse['texte'] = preg_replace_callback('/\x60?\b(?:code_\w+|staff)\b\x60?/iu',
            fn ($m) => self::LIBELLES[mb_strtolower(trim($m[0], "\x60"))] ?? 'code', $reponse['texte']);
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
