<?php

namespace App\Support;

/** Présentation du reçu. Liste fermée : aucun chemin de vue ne vient de la requête. */
enum ReceiptTemplate: string
{
    case Modern = 'modern';
    case Classic = 'classic';

    public function label(): string
    {
        return match ($this) {
            self::Modern => 'Modèle moderne',
            self::Classic => 'Modèle classique',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Modern => 'Présentation aérée, grandes polices possibles.',
            self::Classic => 'Présentation historique : cases encadrées, montant sur fond vert, typographie compacte.',
        };
    }

    /** Explication affichée sous les réglages, quand le modèle restreint les choix. */
    public function notice(): ?string
    {
        return $this === self::Classic
            ? 'Le modèle classique utilise une typographie plus compacte afin de conserver deux exemplaires lisibles sur une seule feuille A4.'
            : null;
    }
}
