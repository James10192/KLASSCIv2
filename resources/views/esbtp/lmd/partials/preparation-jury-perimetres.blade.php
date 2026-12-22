{{-- Une ligne par classe, une case par semestre déjà calculé. --}}
@forelse($groupes as $id => $groupe)
    <fieldset class="prj-classe" data-prj-classe="{{ mb_strtolower($groupe['classe']->name.' '.$groupe['classe']->filiere?->name.' '.$groupe['classe']->niveau?->name, 'UTF-8') }}">
        <legend>{{ $groupe['classe']->name }} <small>{{ collect([$groupe['classe']->filiere?->name, $groupe['classe']->niveau?->name])->filter()->implode(' · ') }}</small></legend>
        @foreach($groupe['semestres'] as $ligne)
            @php $manquants = $groupe['inscrits'] - $ligne->total; @endphp
            @php $fixe = $semestreFixe === (int) $ligne->semestre; @endphp
            @if($fixe)
                {{-- Une case disabled est exclue de FormData. --}}
                <input type="hidden" name="selection[]" value="{{ $id }}-{{ $ligne->semestre }}">
            @endif
            <label class="prj-semestre">
                <input type="checkbox" name="selection[]" @checked($fixe) @disabled($fixe) value="{{ $id }}-{{ $ligne->semestre }}">
                <span><strong>Semestre {{ $ligne->semestre }}</strong>
                    <small>{{ $ligne->total }} {{ $ligne->total > 1 ? 'bulletins calculés' : 'bulletin calculé' }}@if($manquants > 0)<em> · {{ $manquants }} {{ $manquants > 1 ? 'manquants' : 'manquant' }}</em>@endif</small>
                </span>
            </label>
        @endforeach
    </fieldset>
@empty
    <p class="prj-vide">Aucun bulletin LMD calculé pour {{ $semestreFixe ? 'le semestre '.$semestreFixe.' de cette classe' : 'cette année' }}. Générez d’abord les bulletins de la classe, puis revenez ici.</p>
@endforelse
