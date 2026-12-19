<?php

namespace App\Domain\Diplomes;

use App\Helpers\SettingsHelper;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class ConfigurationModele
{
    public const POLICES = ['DejaVu Sans', 'DejaVu Serif', 'DejaVu Sans Mono'];

    public static function blocs(string $type): array
    {
        return $type === 'pv'
            ? ['jury' => 'Séance et formation', 'texte' => 'Texte du jury', 'liste' => 'Décisions individuelles']
            : ['texte' => 'Formule introductive', 'identite' => 'Identité', 'resultat' => 'Diplôme et spécialité', 'details' => 'Jury et mentions'];
    }

    public static function champs(string $type): array
    {
        return $type === 'pv'
            ? ['promotion' => 'Promotion', 'classe' => 'Classe', 'moyenne' => 'Moyennes', 'mention' => 'Mention']
            : ['matricule' => 'Matricule', 'mention' => 'Mention', 'annee' => 'Année universitaire', 'reference_pv' => 'Référence du PV'] + StylesAttestation::IDENTITE;
    }

    public static function initiale(string $type): array
    {
        $pdf = SettingsHelper::getPdfSettings();
        $ecole = SettingsHelper::getSchoolInfo();

        return [
            'etablissement' => $ecole['name'],
            'titre' => ModeleDiplome::TYPES[$type],
            'entete' => $pdf['header_text'],
            'pied' => $pdf['footer_text'],
            'texte' => match ($type) {
                'diplome' => 'La direction certifie que la personne désignée ci-dessous a obtenu le diplôme suivant.',
                'authenticite' => 'La direction certifie que le diplôme désigné ci-dessous est authentique et inscrit au registre de l’établissement.',
                'pv' => 'Après examen des dossiers, le jury a arrêté les décisions suivantes.',
            },
            'mentions' => null,
            'signataire' => $ecole['director_name'],
            'fonction' => $ecole['director_title'],
            'cosignataire' => null,
            'fonction_secondaire' => null,
            'format' => 'A4',
            'orientation' => $type === 'pv' ? 'landscape' : 'portrait',
            'marge' => 16,
            'espacement' => 5,
            'bordure' => 'solid',
            'police' => self::POLICES[0],
            'taille' => 11,
            'couleur' => $pdf['primary_color'] ?? '#0453cb',
            'encre' => $pdf['text_color'] ?? '#1e293b',
            'numerotation' => '{TYPE}-{ANNEE}-{NUM}',
            'blocs' => array_keys(self::blocs($type)),
            'champs' => array_keys(array_diff_key(self::champs($type), StylesAttestation::IDENTITE)),
        ];
    }

    /** Les fichiers et les identifiants d'images n'entrent jamais par ce tableau. */
    public static function valider(string $type, array $valeurs, bool $publication): array
    {
        $texte = fn (int $max, bool $requis = false) => [
            $publication && $requis ? 'required' : 'nullable', 'string', 'max:'.$max, 'not_regex:/[<>]/u',
        ];
        $blocs = array_keys(self::blocs($type));
        $regles = [
            'etablissement' => $texte(140, true),
            'titre' => $texte(100, true),
            'entete' => $texte(200),
            'pied' => $texte(230),
            'texte' => $texte(480, true),
            'mentions' => $texte(280),
            'signataire' => $texte(95, true),
            'fonction' => $texte(95, true),
            'cosignataire' => [...$texte(95), 'required_with:fonction_secondaire'],
            'fonction_secondaire' => [...$texte(95), 'required_with:cosignataire'],
            'format' => ['required', Rule::in(['A4', 'Letter'])],
            'orientation' => ['required', Rule::in(['portrait', 'landscape'])],
            'marge' => ['required', 'integer', 'between:10,28'],
            'espacement' => ['required', 'integer', 'between:2,10'],
            'bordure' => ['required', Rule::in(['none', 'solid', 'double'])],
            'police' => ['required', Rule::in(self::POLICES)],
            'taille' => ['required', 'integer', 'between:9,14'],
            'couleur' => ['required', 'regex:/^#[a-fA-F0-9]{6}$/D'],
            'encre' => ['required', 'regex:/^#[a-fA-F0-9]{6}$/D'],
            'blocs' => ['required', 'array', 'list', 'size:'.count($blocs)],
            'blocs.*' => ['distinct', Rule::in($blocs)],
            'champs' => ['sometimes', 'array', 'list', 'max:'.count(self::champs($type))],
            'champs.*' => ['distinct', Rule::in(array_keys(self::champs($type)))],
            'numerotation' => ['required', 'string', 'max:60', 'regex:/^(?=.*\{TYPE\})(?=.*\{ANNEE\})(?=.*\{NUM\})(?:[A-Z0-9._\/-]|\{TYPE\}|\{ANNEE\}|\{NUM\})+$/D'],
        ];
        if ($type !== 'pv') {
            $regles['style'] = ['sometimes', 'string', Rule::in(array_keys(StylesAttestation::STYLES))];
            $regles['position_cev'] = ['sometimes', Rule::in(['gauche', 'droite'])];
            foreach (StylesAttestation::TEXTES as $cle => [, $max]) {
                $regles[$cle] = $texte($max);
            }
            foreach (StylesAttestation::COULEURS as $cle => $couleur) {
                $regles[$cle] = ['sometimes', ...$regles['couleur']];
            }
            if (in_array($valeurs['style'] ?? '', ['institutionnel', 'ornemental'], true)) {
                $regles['texte'] = $texte(480);
                $valeurs += StylesAttestation::COULEURS;
            }
        }
        $valides = Validator::make($valeurs, $regles, [
            'required' => 'Complétez le champ « :attribute » avant publication.',
            'required_with' => 'Complétez les deux champs du second signataire.',
            'not_regex' => 'Le HTML est interdit. Utilisez du texte brut.',
            'numerotation.regex' => 'Référence attendue avec {TYPE}, {ANNEE}, {NUM}, lettres majuscules, chiffres ou séparateurs . / - _.',
            'blocs.*.distinct' => 'Chaque bloc doit apparaître une seule fois.',
            'blocs.size' => 'Vérifiez la liste des blocs du document.',
        ], [
            'etablissement' => 'Établissement', 'signataire' => 'Nom du signataire',
            'fonction' => 'Fonction du signataire', 'titre' => 'Titre', 'texte' => 'Texte principal',
        ])->validate();

        return Arr::only($valides, array_keys($regles)) + ['champs' => []];
    }
}
