<?php

namespace App\Services\Reinscription;

/**
 * Projection de lecture uniquement : ne recalcule ni moyenne ni décision.
 * La présence d'une note ne prouve pas la couverture de la maquette.
 */
final class SyntheseMoyennesReinscription
{
    public static function depuisAnalyse(array $analyse, int $notesComptees): array
    {
        $source = $analyse['moyenne_source'] ?? null;
        $semestres = $analyse['moyennes_semestres'] ?? null;
        $moyenne = $analyse['moyenne_generale'] ?? null;
        $disponible = $moyenne !== null && match ($source) {
            'aucune_note', 'bulletin_incomplet' => false,
            'bulletin_annuel', 'bulletin_semestre2', 'bulletin_deux_moyennes' => true,
            default => $notesComptees > 0,
        };

        return [
            'decision_disponible' => $disponible,
            'moyenne_decision' => $disponible ? (float) $moyenne : null,
            'moyenne_annuelle' => isset($semestres['moyenne']) ? (float) $semestres['moyenne'] : null,
            'semestres' => $semestres,
            'source' => match ($source) {
                'bulletin_annuel' => 'Moyenne annuelle BTS',
                'bulletin_semestre2' => 'Moyenne du semestre 2',
                'bulletin_deux_moyennes' => 'Règle sur les deux moyennes BTS',
                'bulletin_incomplet' => 'Moyenne requise indisponible',
                'notes_brutes', 'lmd_notes_brutes' => 'Notes brutes (calcul de réinscription)',
                'aucune_note' => 'Aucune note',
                default => 'Source non précisée',
            },
        ];
    }
}
