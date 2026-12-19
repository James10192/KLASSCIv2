@component('esbtp.rapports.entete-semestre', ['title' => $title, 'report' => $report])
    @include('esbtp.rapports.style-pilotage-pdf')
    @if($kind === 'trimestre')
        @include('esbtp.rapports.semestre-pdf')
    @else
        @include('esbtp.rapports.bilan-pdf')
    @endif
@endcomponent
