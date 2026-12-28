@extends('layouts.app')
@section('title', 'Jurys de délibération LMD')

@push('styles')
<style>
[x-cloak]{display:none !important;}
.juy-hero{background:linear-gradient(135deg,#0a3d8f,#0453cb,#3b7ddb);border-radius:18px;padding:2rem 2.5rem 1.5rem;color:#fff;margin-bottom:1.25rem;}
.juy-hero-top{display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:1rem;}
.juy-hero-left{display:flex;align-items:center;gap:1rem;}
.juy-hero-icon{width:52px;height:52px;border-radius:14px;background:rgba(255,255,255,.12);backdrop-filter:blur(8px);border:1px solid rgba(255,255,255,.15);display:flex;align-items:center;justify-content:center;font-size:1.35rem;color:#fff;}
.juy-hero h1{margin:0;font-size:1.45rem;font-weight:700;color:#fff;}
.juy-hero p{margin:0;color:rgba(255,255,255,.7);font-size:.88rem;}
.juy-btn{padding:.5rem 1rem;border-radius:10px;font-size:.82rem;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:.4rem;text-decoration:none;border:1px solid;}
.juy-btn--glass{background:rgba(255,255,255,.15);color:#fff;border-color:rgba(255,255,255,.2);}
.juy-btn--white{background:#fff;color:#0453cb;border-color:transparent;}
.juy-kpis{display:flex;gap:.75rem;margin-top:1.5rem;flex-wrap:wrap;}
.juy-kpi{flex:1;min-width:160px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.15);border-radius:12px;padding:.9rem 1rem;display:flex;align-items:center;gap:.75rem;}
.juy-kpi-icon{width:38px;height:38px;border-radius:10px;background:rgba(255,255,255,.15);display:flex;align-items:center;justify-content:center;font-size:1rem;color:#fff;}
.juy-kpi-value{font-size:1.35rem;font-weight:700;color:#fff;line-height:1;}
.juy-kpi-label{font-size:.72rem;color:rgba(255,255,255,.65);margin-top:.2rem;text-transform:uppercase;letter-spacing:.5px;}
.juy-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;}
.juy-table{width:100%;border-collapse:separate;border-spacing:0;font-size:.85rem;}
.juy-table th{background:#f8fafc;color:#475569;font-weight:600;font-size:.7rem;text-transform:uppercase;letter-spacing:.5px;padding:.7rem .9rem;text-align:left;border-bottom:1px solid #e2e8f0;}
.juy-table td{padding:.85rem .9rem;border-bottom:1px solid #f1f5f9;}
.juy-table tbody tr:hover{background:#f8fafc;}
.juy-status{display:inline-flex;padding:.18rem .5rem;border-radius:5px;font-size:.68rem;font-weight:700;text-transform:uppercase;}
.juy-status--preparation{background:rgba(100,116,139,.10);color:#475569;}
.juy-status--en_cours{background:rgba(245,158,11,.10);color:#b45309;}
.juy-status--clos{background:rgba(4,83,203,.10);color:#0453cb;}
.juy-status--publie{background:rgba(16,185,129,.15);color:#047857;}
.juy-status--archive{background:rgba(100,116,139,.10);color:#475569;}
.juy-empty{padding:3rem 1.5rem;text-align:center;color:#64748b;}
.juy-empty i{font-size:2.5rem;color:#cbd5e1;margin-bottom:1rem;}
.juy-filters{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:.85rem 1.25rem;display:flex;gap:.6rem;flex-wrap:wrap;align-items:center;margin-bottom:1.25rem;}
.juy-filter{display:flex;align-items:center;gap:.4rem;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:.4rem .65rem;font-size:.82rem;}
.juy-filter label{color:#64748b;font-size:.7rem;text-transform:uppercase;letter-spacing:.5px;}
.juy-filter select{border:none;background:transparent;outline:none;}
.juy-modal{position:fixed;inset:0;background:rgba(15,23,42,.65);z-index:1050;display:flex;align-items:center;justify-content:center;padding:1rem;}
.juy-modal-body{background:#fff;border-radius:16px;padding:1.5rem;max-width:560px;width:100%;box-shadow:0 25px 60px rgba(0,0,0,.3);}
</style>
@endpush

@section('content')
<div x-data="juryIndex()">

<div class="juy-hero">
    <div class="juy-hero-top">
        <div class="juy-hero-left">
            <div class="juy-hero-icon"><i class="fas fa-gavel"></i></div>
            <div>
                <h1>Jurys de délibération LMD</h1>
                <p>Année <strong>{{ $annee->display_name ?? '—' }}</strong> · workflow UEMOA + PV légal archivé 5 ans</p>
            </div>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:.5rem;">
            @can('module.lmd.access')
                @can('lmd.harmonisation.view')
                    @if(auth()->user()->can('lmd.harmonisation.configure') || \App\Services\LMD\HarmonisationSeance::options()['active'])
                        <a class="juy-btn juy-btn--white" href="{{ route('harmonisation.index') }}"><i class="fas fa-scale-balanced"></i> Harmonisation</a>
                    @endif
                @endcan
            @endcan
            @include('esbtp.lmd.partials.preparation-jury', ['bouton' => 'juy-btn juy-btn--glass'])
            @can('lmd.jury.preside')
            <button type="button" @click="modalCreate=true" class="juy-btn juy-btn--white">
                <i class="fas fa-plus"></i> Nouveau jury
            </button>
            @endcan
        </div>
    </div>

    <div class="juy-kpis">
        <div class="juy-kpi"><div class="juy-kpi-icon"><i class="fas fa-gavel"></i></div>
            <div><div class="juy-kpi-value">{{ $kpis['total'] }}</div><div class="juy-kpi-label">Total jurys</div></div></div>
        <div class="juy-kpi"><div class="juy-kpi-icon"><i class="fas fa-hourglass-start"></i></div>
            <div><div class="juy-kpi-value">{{ $kpis['preparation'] }}</div><div class="juy-kpi-label">En préparation</div></div></div>
        <div class="juy-kpi"><div class="juy-kpi-icon"><i class="fas fa-scale-balanced"></i></div>
            <div><div class="juy-kpi-value">{{ $kpis['en_cours'] }}</div><div class="juy-kpi-label">En cours</div></div></div>
        <div class="juy-kpi"><div class="juy-kpi-icon"><i class="fas fa-flag-checkered"></i></div>
            <div><div class="juy-kpi-value">{{ $kpis['publies'] }}</div><div class="juy-kpi-label">Publiés</div></div></div>
    </div>
</div>

@include('esbtp.lmd.partials.premium-filters', [
    'action' => route('esbtp.lmd.jurys.index'),
    'annees' => $annees,
    'annee' => $annee,
    'classes' => $classes,
    'parcours' => $parcours,
])

<div class="juy-card">
    @if($jurys->isEmpty())
    <div class="juy-empty">
        <i class="fas fa-gavel"></i>
        @if($limiteAuxSiens ?? false)
            <h3 style="margin:.25rem 0;color:#1e293b;">Aucun jury dont vous êtes membre</h3>
            <p style="margin:0;">Une délibération n'est consultable que par les membres du jury qui l'a prononcée. Demandez au président du jury de vous ajouter à sa composition.</p>
        @else
            <h3 style="margin:.25rem 0;color:#1e293b;">Aucun jury</h3>
            @can('lmd.jury.preside')
                <p style="margin:0;">Créez un jury de délibération pour démarrer le workflow.</p>
            @else
                <p style="margin:0;">Aucun jury n'a encore été créé pour cette année universitaire.</p>
            @endcan
        @endif
    </div>
    @else
    <table class="juy-table">
        <thead><tr><th>Libellé</th><th>Date</th><th>Parcours/Classe</th><th>Membres</th><th>Statut</th><th>PV</th><th></th></tr></thead>
        <tbody id="juy-tbody">
        @foreach($jurys as $j)
        @include('esbtp.lmd.jurys._ligne')
        @endforeach
        </tbody>
    </table>
    <x-liste-infinie :paginateur="$jurys" cible="#juy-tbody" libelle="jurys" />
    @endif
</div>

{{-- Modal Create --}}
<div class="juy-modal" x-show="modalCreate" x-cloak @keydown.escape.window="modalCreate=false">
    <div class="juy-modal-body" @click.outside="modalCreate=false">
        <h2 style="margin:0 0 1rem;color:#0453cb;font-size:1.15rem;"><i class="fas fa-gavel"></i> Nouveau jury</h2>
        <form method="POST" action="{{ route('esbtp.lmd.jurys.store') }}">
            @csrf
            <input type="hidden" name="annee_universitaire_id" value="{{ $annee->id }}">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;">
                <div style="grid-column:1/-1;">
                    <label style="font-size:.72rem;color:#475569;font-weight:600;text-transform:uppercase;">Libellé *</label>
                    <input type="text" name="libelle" required maxlength="255" style="width:100%;padding:.5rem;border:1px solid #e2e8f0;border-radius:8px;" placeholder="Ex: Délibération S1 L1 Droit 2025-2026">
                </div>
                <div>
                    <label style="font-size:.72rem;color:#475569;font-weight:600;text-transform:uppercase;">@rang('parcours')</label>
                    <x-au-select name="parcours_id" placeholder="Tous les parcours" icon="fa-route" :searchable="$parcours->count() > 8" :options="$parcours->pluck('name', 'id')" />
                </div>
                <div>
                    <label style="font-size:.72rem;color:#475569;font-weight:600;text-transform:uppercase;">Classe</label>
                    <x-au-select name="classe_id" placeholder="Toutes les classes" icon="fa-chalkboard" :searchable="$classes->count() > 8" :options="$classes->pluck('name', 'id')" />
                </div>
                <div>
                    <label style="font-size:.72rem;color:#475569;font-weight:600;text-transform:uppercase;">Session liée</label>
                    <x-au-select name="session_id" placeholder="Aucune session" icon="fa-clock" :searchable="$sessions->count() > 8" :options="$sessions->pluck('libelle', 'id')" />
                </div>
                <div>
                    <label style="font-size:.72rem;color:#475569;font-weight:600;text-transform:uppercase;">Semestre</label>
                    <x-au-select name="semestre" placeholder="Semestre" icon="fa-layer-group" :options="collect(range(1, \App\Models\ESBTPNiveauEtude::SEMESTRE_LMD_MAX))->mapWithKeys(fn ($s) => [$s => 'Semestre '.$s])" />
                </div>
                <div style="grid-column:1/-1;">
                    <label style="font-size:.72rem;color:#475569;font-weight:600;text-transform:uppercase;">Date du jury</label>
                    <input type="date" name="date_jury" style="width:100%;padding:.5rem;border:1px solid #e2e8f0;border-radius:8px;">
                </div>
                <label style="grid-column:1/-1;display:flex;align-items:flex-start;gap:.55rem;padding:.65rem .75rem;border:1px solid rgba(4,83,203,.2);background:rgba(4,83,203,.05);border-radius:10px;cursor:pointer;">
                    <input type="hidden" name="reprendre_composition" value="0">
                    <input type="checkbox" name="reprendre_composition" value="1" checked style="margin-top:.2rem;accent-color:#0453cb;">
                    <span style="font-size:.84rem;color:#1e293b;">
                        <strong>Reprendre la composition du dernier jury</strong>
                        <span style="display:block;font-size:.76rem;color:#64748b;">Président, assesseurs et secrétaire du dernier jury de ce parcours ou de cette classe. Chaque membre reste modifiable.</span>
                    </span>
                </label>
            </div>
            <div style="margin-top:1.25rem;display:flex;gap:.5rem;justify-content:flex-end;">
                <button type="button" @click="modalCreate=false" style="padding:.5rem 1rem;border-radius:8px;border:1px solid #e2e8f0;background:#f1f5f9;color:#475569;font-weight:600;cursor:pointer;">Annuler</button>
                <button type="submit" style="padding:.5rem 1rem;border-radius:8px;border:none;background:#0453cb;color:#fff;font-weight:600;cursor:pointer;">Créer</button>
            </div>
        </form>
    </div>
</div>

</div>

@push('scripts')
<script>
function juryIndex(){ return { modalCreate: false, init(){} }; }
</script>
@endpush
@endsection
