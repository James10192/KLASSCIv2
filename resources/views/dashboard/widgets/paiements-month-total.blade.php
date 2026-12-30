@php
    $financesWidgets = $financesWidgets ?? app(\App\Domain\Comptabilite\TableauDeBord\IndicateursWidgetsFinanciers::class);
    $annee = \App\Models\ESBTPAnneeUniversitaire::getCurrent();
    $startMonth = today()->startOfMonth();
    $total = $financesWidgets->encaissementsDuMois()->sum('total');
@endphp

<x-dw-widget
    :icon="$widget['icon'] ?? 'fa-coins'"
    :label="$widget['label']"
    :value="$annee ? number_format((float) $total, 0, ',', ' ') : '—'"
    unit="FCFA"
    :hint="$annee ? $annee->name . ' · depuis le ' . $startMonth->format('d/m/Y') : 'Année à définir'"
    :color="$widget['color'] ?? 'primary'"
/>
