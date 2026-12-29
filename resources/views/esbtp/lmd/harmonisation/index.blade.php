@extends('layouts.app')
@section('title', 'Harmonisation des notes')
@push('styles')
    @include('esbtp.lmd.harmonisation.style')
@endpush
@push('scripts')
    <script src="{{ asset('js/lmd-harmonisation.js') }}?v={{ filemtime(public_path('js/lmd-harmonisation.js')) }}"></script>
@endpush
@section('content')
<div class="jhm jhm-stack" x-data="harmonisationJury(@js($base), @js($jury?->id), @js($options))">
    <header class="jhm-hero jhm-bar">
        <div class="jhm-row">
            <div class="jhm-hero-icon"><i class="fas fa-scale-balanced" aria-hidden="true"></i></div>
            <div><h1>{{ $jury?->libelle ?? 'Harmonisation des notes' }}</h1>
                @if($jury)
                    <p>@if(!empty($departement)){{ $departement }} · @endif{{ $jury->semestre ? 'Semestre '.$jury->semestre : 'Jury annuel' }} · <span x-text="ready ? 'Dossiers · '+etat.dossiers.length+' / Propositions en attente · '+drafts.length : 'Harmonisation des notes'"></span></p>
                @else
                    <p>Jurys · {{ count($jurys) }} &nbsp; Ajustements validés · {{ collect($jurys)->sum('valides') }}</p>
                @endif
            </div>
        </div>
        @if($jury)
            <a class="jhm-btn jhm-glass" href="{{ $base }}" x-show="!pilot"><i class="fas fa-arrow-left"></i> Tous les jurys</a>
            <button class="jhm-btn" x-cloak x-show="pilot" @click="project('stop')" :disabled="busy">Arrêter la projection</button>
        @endif
    </header>
    <noscript>Activez JavaScript pour préparer et simuler les ajustements en séance.</noscript>
    <div x-cloak x-show="error" x-ref="error" tabindex="-1" role="alert" class="jhm-error" style="white-space:pre-line" x-text="error"></div>
    <div x-cloak x-show="message" class="jhm-info" role="status" x-text="message"></div>
    @if(!$jury)
        @if($droits['configure'])
            <details class="jhm-sheet" @if(!$options['active']) open @endif>
                <summary>Réglages de l’établissement</summary>
                <form class="jhm-stack" @submit.prevent="saveOptions()">
                    <label class="jhm-check"><input type="checkbox" x-model="options.active">Activer l’harmonisation LMD</label>
                    <label class="jhm-check"><input type="checkbox" x-model="options.double">Exiger une validation par une autre personne</label>
                    <label class="jhm-check"><input type="checkbox" x-model="options.pv">Exiger le PV signé avant validation semestrielle</label>
                    <fieldset><legend class="fs-6">Identification à l’écran de salle</legend>
                        <div class="jhm-row">
                            @foreach(['code'=>'Numéro anonyme','matricule'=>'Matricule','nom'=>'Nom et matricule'] as $value=>$label)
                                <label class="jhm-check"><input type="radio" value="{{ $value }}" x-model="options.affichage">{{ $label }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div><button class="jhm-btn jhm-main" :disabled="busy">Enregistrer les réglages</button></div>
                </form>
            </details>
        @endif
        <p class="jhm-info" x-show="!enabled" x-cloak>L’harmonisation est désactivée pour cet établissement.</p>
        @can('lmd.departements.view')
            <div class="jhm-row"><a class="jhm-btn" href="{{ route('departements.index') }}"><i class="fas fa-sitemap"></i> Départements académiques</a></div>
            @if($options['active'])
                @include('esbtp.lmd.harmonisation.synthese')
            @endif
        @endcan
        @if(!empty($attente))
            @include('esbtp.lmd.harmonisation.attente', $attente)
        @endif
        @include('esbtp.lmd.harmonisation.progression')
        @php($groupes = collect($jurys)->groupBy('departement')->values())
        @php($libelles = $groupes->map(fn($g) => $g->map(fn($j) => implode(' ', [$j['departement'], $j['classe'], $j['libelle']]))->values()))
        <section class="jhm-sheet jhm-stack" x-show="enabled" x-cloak x-data="{ groupes: @js($libelles) }">
            <div class="jhm-bar">
                <h2>Ordre de passage</h2>
                @if(count($jurys))
                    <label>Rechercher<input type="search" x-ref="jurySearch" placeholder="Département, classe, jury" x-model.debounce.200ms="classeSearch"></label>
                @endif
            </div>
            @forelse($groupes as $i => $group)
                @php($department = $group->first()['departement'])
                <details open x-show="groupes[{{ $i }}].some(texte => correspondance(texte))">
                    <summary>{{ $department ?: 'Autres classes' }} · {{ $group->count() }} {{ $group->count()>1 ? 'jurys' : 'jury' }}</summary>
                    @foreach($group as $j)
                        <div class="jhm-bar py-2 border-bottom" x-show="correspondance(groupes[{{ $i }}][{{ $loop->index }}])">
                            <div><strong>{{ $j['classe'] }} · {{ $j['libelle'] }}</strong>
                                <small>{{ $j['semestre'] ? 'Semestre '.$j['semestre'] : 'Année' }} · {{ str_replace('_',' ',$j['status']) }} · {{ $j['valides'] }} / {{ $j['total'] }} ajustements validés</small>
                            </div>
                            <a class="jhm-btn" href="{{ route('harmonisation.jury',$j['id']) }}">Ouvrir le jury <i class="fas fa-arrow-right"></i></a>
                        </div>
                    @endforeach
                </details>
            @empty
                <div class="jhm-info jhm-bar">
                    <div>
                        <h3>Aucun jury à afficher pour le moment</h3>
                        <p>Les jurys de classe apparaissent ici dès leur création, selon votre périmètre de consultation.</p>
                    </div>
                    @can('lmd.jury.view')
                        @canany(['admin.access', 'identity.direct_studies', 'identity.registrar', 'identity.registrar_clerk'])
                            <a class="jhm-btn" href="{{ route('esbtp.lmd.jurys.index') }}">Consulter les jurys <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                        @endcanany
                    @endcan
                </div>
            @endforelse
            @if(count($jurys))
                <div class="jhm-info jhm-bar" x-show="!groupes.some(g => g.some(texte => correspondance(texte)))">
                    <p role="status">Aucun jury ne correspond à cette recherche.</p>
                    <button type="button" class="jhm-btn" @click="classeSearch=''; $refs.jurySearch.focus()">Effacer la recherche</button>
                </div>
            @endif
        </section>
    @else
        <p role="status" x-show="!ready && busy">Chargement des dossiers…</p>
        @include('esbtp.lmd.harmonisation.reprise')
        <div x-cloak x-show="ready && !stale && !recovery" class="jhm-stack" x-ref="reviewStatus" tabindex="-1">
            <p class="jhm-info" x-show="etat.verrouille">Jury verrouillé. Les ajustements sont en lecture seule.</p>
            @include('esbtp.lmd.harmonisation.controles')
            @include('esbtp.lmd.harmonisation.preparation')
            @include('esbtp.lmd.harmonisation.dossiers')
            @include('esbtp.lmd.harmonisation.revue')
        </div>
        <dialog x-ref="confirm" aria-labelledby="jhm-confirm">
            <div class="jhm-stack">
                <h2 id="jhm-confirm" x-text="confirmationText"></h2>
                <div class="jhm-row justify-content-end">
                    <button class="jhm-btn" autofocus @click="$refs.confirm.close()">Retour</button>
                    <button class="jhm-btn jhm-main" @click="confirmAction()">Confirmer</button>
                </div>
            </div>
        </dialog>
    @endif
</div>
@endsection
