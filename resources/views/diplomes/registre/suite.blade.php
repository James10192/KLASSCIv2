@if($pages->hasMorePages())
    <a class="dip-btn secondary" data-dip-next href="{{ $pages->nextPageUrl() }}">Charger plus</a>
@endif
