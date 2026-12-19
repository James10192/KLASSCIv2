@php
    $periodeRapport = implode(' · ', array_filter([
        $report['periode_label'] ?? null,
        !empty($report['annee']) ? 'Année universitaire '.$report['annee'] : null,
    ]));
@endphp
<x-pdf-document :title="$title" :subtitle="$periodeRapport" orientation="portrait">
    {{ $slot }}
</x-pdf-document>
