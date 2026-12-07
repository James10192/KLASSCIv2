<div data-of-rows class="d-grid gap-3">
@foreach($organismes as $organisme)
    @include('esbtp.organismes-financeurs._carte')
@endforeach
</div>
<div data-of-pagination class="mt-3">
    <p class="text-muted py-4 text-center" data-of-vide @if($organismes->total() > 0) hidden @endif>Aucun organisme ne correspond à ces critères.</p>
    <p class="text-muted small"><span data-of-total>{{ $organismes->total() }}</span> organisme(s)</p>
    @if($organismes->nextPageUrl())
        <a class="ofi-btn" data-of-next href="{{ $organismes->nextPageUrl() }}">Charger plus</a>
    @endif
    <noscript>{{ $organismes->links() }}</noscript>
</div>
