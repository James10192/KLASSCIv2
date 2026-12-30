@php
    $financesWidgets = $financesWidgets ?? app(\App\Domain\Comptabilite\TableauDeBord\IndicateursWidgetsFinanciers::class);
    $anneeEnCours = \App\Models\ESBTPAnneeUniversitaire::getCurrent();
    $balance = $anneeEnCours ? $financesWidgets->resteAnnuel($anneeEnCours->id) : null;
@endphp

<x-dw-widget
    :icon="$widget['icon'] ?? 'fa-balance-scale'"
    :label="$widget['label']"
    :value="$balance === null ? '—' : number_format($balance, 0, ',', ' ')"
    unit="FCFA"
    :hint="$anneeEnCours ? $anneeEnCours->name . ' · hors reliquats' : 'Année à définir'"
    :color="$widget['color'] ?? 'warning'"
/>
