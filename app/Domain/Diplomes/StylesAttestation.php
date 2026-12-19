<?php

namespace App\Domain\Diplomes;

use InvalidArgumentException;

final class StylesAttestation
{
    public const STYLES = [
        'classique' => 'Classique · blocs modulaires',
        'institutionnel' => 'Institutionnel · lettre',
        'ornemental' => 'Ornemental · certificat encadré',
    ];

    public const COULEURS = [
        'couleur_reference' => '#A73246',
        'couleur_cadre' => '#202426',
        'accent_cadre' => '#E7D780',
    ];

    public const TEXTES = [
        'titre_avis' => ['Titre de l’avis', 70],
        'libelle_specialite' => ['Libellé de la spécialité', 60],
        'libelle_mention' => ['Libellé de la mention', 60],
        'ville' => ['Ville de délivrance', 90],
        'sigle' => ['Sigle de l’établissement', 40],
        'lieu_jury' => ['Lieu du jury', 120],
        'instance_jury' => ['Instance de délibération', 120],
    ];

    public const IDENTITE = [
        'naissance' => 'Date et lieu de naissance',
        'nationalite' => 'Nationalité',
        'civilite' => 'Civilité',
    ];

    public static function appliquer(string $type, string $style, array $config): array
    {
        if (!in_array($type, ['diplome', 'authenticite'], true) || !isset(self::STYLES[$style])) {
            throw new InvalidArgumentException('Présentation inconnue pour cette attestation.');
        }
        if ($style === 'classique') {
            $cles = ['titre', 'texte', 'format', 'orientation', 'marge', 'espacement', 'bordure', 'police', 'taille', 'couleur', 'encre', 'champs'];

            return ['style' => $style] + array_intersect_key(ConfigurationModele::initiale($type), array_flip($cles)) + $config;
        }

        $lettre = $style === 'institutionnel';

        return [
            'style' => $style,
            'titre' => $type === 'authenticite' ? 'Attestation d’authenticité de diplôme' : 'Attestation du diplôme de {diplome}',
            'texte' => null,
            'format' => 'A4',
            'orientation' => 'portrait',
            'marge' => 16,
            'espacement' => 5,
            'bordure' => $lettre ? 'none' : 'double',
            'police' => $lettre ? 'DejaVu Serif' : 'DejaVu Sans',
            'taille' => $lettre ? 11 : 10,
            'couleur' => '#187346',
            'encre' => '#202426',
            'champs' => ['mention', 'naissance', 'civilite', ...($type === 'authenticite' ? ['nationalite'] : [])],
        ] + self::COULEURS + $config;
    }
}
