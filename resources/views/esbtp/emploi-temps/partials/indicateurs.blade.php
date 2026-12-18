@php
    $edtExpiresCount = $emploisTemps->filter(fn ($edt) => $edt->statutPeriode() === 'expired')->count();
    $classesSansEdtCount = $timetableShortcut['missing'] ?? 0;
@endphp
{{-- Alert strip conditionnelle : visible uniquement si des EDT sont expirés --}}
@if(($edtExpiresCount ?? 0) > 0)
    <div class="et-alert-strip" role="alert">
        <div class="et-alert-strip__icon"><i class="fas fa-circle-exclamation"></i></div>
        <div class="et-alert-strip__body">
            <strong>{{ $edtExpiresCount }}</strong> emploi{{ $edtExpiresCount > 1 ? 's' : '' }} du temps expiré{{ $edtExpiresCount > 1 ? 's' : '' }}
            <span class="et-alert-strip__hint">— à renouveler pour éviter toute rupture de planning</span>
        </div>
        <button type="button" class="et-alert-strip__action" @click="statusFilter = 'expired'; document.getElementById('emploisListAnchor')?.scrollIntoView({behavior:'smooth', block:'start'})">
            Voir les expirés
            <i class="fas fa-arrow-right"></i>
        </button>
    </div>
@endif

{{-- Chips filtrantes (Alpine) : filtrage client-side des cards par statut --}}
<div class="et-chips-bar">
    <button type="button" class="et-chip" :class="{ 'is-active': statusFilter === 'all' }" @click="statusFilter = 'all'">
        <span class="et-chip__label">Tout</span>
        <span class="et-chip__count">{{ $emploisTemps->count() }}</span>
    </button>
    <button type="button" class="et-chip" :class="{ 'is-active': statusFilter === 'active' }" @click="statusFilter = 'active'">
        <span class="et-chip__dot et-chip__dot--success"></span>
        <span class="et-chip__label">Actif</span>
        <span class="et-chip__count">{{ $emploisTempsActifs->count() }}</span>
    </button>
    <button type="button" class="et-chip" :class="{ 'is-active': statusFilter === 'inactive' }" @click="statusFilter = 'inactive'">
        <span class="et-chip__label">Inactif</span>
        <span class="et-chip__count">{{ $emploisTemps->count() - $emploisTempsActifs->count() }}</span>
    </button>
    <button type="button" class="et-chip" :class="{ 'is-active': statusFilter === 'expired' }" @click="statusFilter = 'expired'">
        <span class="et-chip__dot et-chip__dot--danger"></span>
        <span class="et-chip__label">Expiré</span>
        <span class="et-chip__count">{{ $edtExpiresCount ?? 0 }}</span>
    </button>
    <div class="et-chips-separator"></div>
    @can('timetables.create')
    @if(($classesSansEdtCount ?? 0) > 0)
        <button type="button"
                class="et-chip et-chip--link"
                data-bs-toggle="modal"
                data-bs-target="#quickGenerateModal">
            <span class="et-chip__dot et-chip__dot--muted"></span>
            <span class="et-chip__label">{{ $classesSansEdtCount }} classe{{ $classesSansEdtCount > 1 ? 's' : '' }} sans emploi du temps sur l’année</span>
            <i class="fas fa-arrow-right"></i>
        </button>
    @endif
    @endcan
</div>
