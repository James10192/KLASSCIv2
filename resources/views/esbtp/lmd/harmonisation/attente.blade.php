@php($total = $groupes->sum(fn($classes) => $classes->count()))
<details class="jhm-sheet" x-show="enabled" x-cloak @if(!count($jurys) && $total <= 10) open @endif>
    <summary>
        <i class="fas fa-calendar-days me-2" aria-hidden="true"></i>
        {{ $total }} {{ $total === 1 ? 'classe' : 'classes' }} en attente de jury · {{ $annee->name }}
    </summary>
    <div class="jhm-stack">
        <p>Ces classes n’ont encore aucun jury pour cette année. Elles rejoindront l’ordre de passage dès la création de leur premier jury, selon vos droits.</p>
        @foreach($groupes as $id => $classes)
            <section>
                <h3>{{ $noms->get($id, 'Autres classes') }} · {{ $classes->count() }}</h3>
                @foreach($classes as $classe)
                    <div class="jhm-bar py-2 border-bottom">
                        <strong>{{ $classe->name }}</strong>
                        @if($preparer)
                            <a class="jhm-btn" aria-label="Préparer un jury pour {{ $classe->name }}"
                               href="{{ route('esbtp.lmd.jurys.index', ['annee_universitaire_id' => $annee->id, 'departement_id' => $classe->departement_id, 'classe_id' => $classe->id, 'nouveau' => 1]) }}">
                                Préparer un jury <i class="fas fa-arrow-right" aria-hidden="true"></i>
                            </a>
                        @endif
                    </div>
                @endforeach
            </section>
        @endforeach
    </div>
</details>
