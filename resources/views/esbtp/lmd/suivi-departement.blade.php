@extends('layouts.app')
@section('title', 'Suivi pédagogique')
@push('styles')
@include('esbtp.lmd.harmonisation.style')
<style>
.dsu-layout{display:grid;grid-template-columns:minmax(240px,26%) minmax(0,1fr);gap:1rem;align-items:start}
.dsu-nav{max-height:65vh;overflow:auto}
.dsu-nav a{display:block;padding:.8rem;border-left:3px solid transparent;text-decoration:none;color:var(--ink)}
.dsu-nav a:is(:hover,[aria-current]){background:var(--light);border-color:var(--blue);color:var(--blue)}
@media(max-width:850px){.dsu-layout{grid-template-columns:minmax(0,1fr)}.dsu-nav{max-height:12rem}}
@media print{.dsu-layout{display:block}.dsu-nav,.dsu-controls{display:none}}
</style>
@endpush
@section('content')
<main class="jhm jhm-stack">
    <header class="jhm-hero jhm-bar">
        <div class="jhm-row"><div class="jhm-hero-icon"><i class="fas fa-book-open" aria-hidden="true"></i></div>
        <div><h1>Suivi pédagogique</h1><p>{{ $classes->count() }} classes accessibles · Départements académiques</p></div></div>
        <a class="jhm-btn jhm-glass" href="{{ route('departements.index') }}">Départements</a>
    </header>
    @if(!$classe)
        <p class="jhm-info">Aucune classe à afficher pour les années actives.
            @can('lmd.departements.manage')
                Ouvrez « Départements » pour vérifier l’année et les formations rattachées.
            @else
                Demandez à la scolarité de vérifier vos affectations et les classes rattachées.
            @endcan
        </p>
    @else
    <div class="dsu-layout">
        <aside class="jhm-sheet jhm-stack dsu-controls" x-data="{q:''}">
            <label>Rechercher une classe<input type="search" x-model.debounce.150ms="q" placeholder="Classe ou année"></label>
            <nav aria-label="Classes" class="dsu-nav">
            @foreach($classes as $c)
                <a href="{{ route('departements.suivi',['classe'=>$c->id, 'annee'=>$c->annee_universitaire_id]) }}" @if($classe === $c) aria-current="page" @endif
                   x-show="$el.textContent.toLowerCase().includes(q.trim().toLowerCase())">
                   <strong>{{ $c->name }}</strong><small>{{ $c->anneeUniversitaire?->name }}</small>
                </a>
            @endforeach
            </nav>
        </aside>
        <div class="jhm-stack">
            <h2>{{ $classe->name }} · {{ $classe->anneeUniversitaire?->name }}</h2>
            @if($stats !== null)
                <section class="jhm-sheet jhm-stack"><h3>Moyennes des bulletins publiés</h3>
                @forelse($stats as $s)
                    <div class="jhm-bar"><strong>Semestre {{ $s->semestre }}</strong><span>{{ $s->effectif }} étudiants</span>
                    <strong>{{ $s->moyenne === null ? '—' : number_format($s->moyenne,2,',',' ').' / 20' }}</strong></div>
                @empty <p>Aucun bulletin publié.</p> @endforelse
                </section>
            @endif
            @if($ues !== null)
                <details class="jhm-sheet" open><summary>Maquette · {{ $classe->parcours?->name }}</summary>
                @forelse($ues as $ue)
                    <div class="jhm-bar py-2 border-bottom"><span>S{{ $ue->pivot->semestre }} · {{ $ue->name }}</span><strong>{{ $ue->pivot->credit ?? $ue->credit }} crédits</strong></div>
                @empty <p>Aucune unité associée à ces semestres.</p> @endforelse
                </details>
            @endif
            @if($notes !== null)
                <section class="jhm-sheet jhm-stack"><h3>Résultats individuels publiés</h3>
                    <div class="jhm-scroll"><table><thead><tr><th>Étudiant</th><th>Semestre</th><th>Moyenne</th><th>Crédits</th></tr></thead><tbody>
                    @forelse($notes as $b)
                        <tr><td>{{ $b->etudiant?->nom_complet ?? '—' }}</td><td>S{{ $b->semestre }}</td><td>{{ $b->moyenne_generale === null ? '—' : number_format($b->moyenne_generale,2,',',' ') }}</td><td>{{ $b->credits_capitalises }} / {{ $b->credits_totaux }}</td></tr>
                    @empty <tr><td colspan="4">Aucun résultat publié.</td></tr> @endforelse
                    </tbody></table></div>
                    {{ $notes->links() }}
                </section>
            @endif
        </div>
    </div>
    @endif
</main>
@endsection
