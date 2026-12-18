@extends('layouts.app')

@section('title', 'Gestion des présences')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard-moderne.css') }}?v={{ @filemtime(public_path('css/dashboard-moderne.css')) ?: '1' }}">
<style>
    /* ── KPI Cards ────────────────────────────────────────────── */
    .att-kpi-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 12px;
        margin-bottom: 16px;
    }

    .att-kpi-card {
        background: #fff;
        border-radius: var(--radius-large);
        padding: 16px;
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: center;
        gap: 6px;
        border: 1px solid rgba(0,0,0,0.06);
        box-shadow: 0 2px 12px rgba(0,0,0,0.06);
        position: relative;
        overflow: hidden;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .att-kpi-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 24px rgba(0,0,0,0.10);
    }

    .att-kpi-card::after {
        content: '';
        position: absolute;
        top: 0; left: 0;
        width: 100%; height: 4px;
        border-radius: var(--radius-large) var(--radius-large) 0 0;
    }

    .att-kpi-card.kpi-green::after  { background: #10b981; }
    .att-kpi-card.kpi-red::after    { background: #e53e3e; }
    .att-kpi-card.kpi-orange::after { background: #f97316; }
    .att-kpi-card.kpi-blue::after   { background: #0453cb; }

    .att-kpi-icon {
        grid-column: 2; grid-row: 1 / 3;
        width: 32px; height: 32px;
        border-radius: 12px;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.25rem; color: #fff;
    }

    .att-kpi-card.kpi-green  .att-kpi-icon { background: #10b981; }
    .att-kpi-card.kpi-red    .att-kpi-icon { background: #e53e3e; }
    .att-kpi-card.kpi-orange .att-kpi-icon { background: #f97316; }
    .att-kpi-card.kpi-blue   .att-kpi-icon { background: #0453cb; }

    .att-kpi-label {
        font-size: 0.78rem; font-weight: 700;
        text-transform: uppercase; letter-spacing: 0.6px;
        color: var(--text-secondary);
    }

    .att-kpi-value {
        font-size: 1.8rem; font-weight: 800; line-height: 1;
        color: var(--text-primary);
    }

    .att-kpi-meta, .att-kpi-bar { grid-column: 1 / -1; flex-wrap: wrap; }
    .att-kpi-meta {
        font-size: 0.8rem; color: var(--text-secondary);
        display: flex; align-items: center; gap: 0.4rem;
    }

    .att-kpi-bar {
        height: 4px; border-radius: 2px;
        background: rgba(0,0,0,0.06); overflow: hidden; margin-top: auto;
    }

    .att-kpi-bar-fill {
        height: 100%; border-radius: 2px;
        transition: width 0.8s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .att-kpi-card.kpi-green  .att-kpi-bar-fill { background: #10b981; }
    .att-kpi-card.kpi-red    .att-kpi-bar-fill { background: #e53e3e; }
    .att-kpi-card.kpi-orange .att-kpi-bar-fill { background: #f97316; }
    .att-kpi-card.kpi-blue   .att-kpi-bar-fill { background: #0453cb; }

    /* ── Coordinator Section ─────────────────────────────────── */
    .coord-section {
        background: #fff;
        border-radius: var(--radius-large);
        border: 1px solid rgba(0,0,0,0.06);
        box-shadow: 0 2px 12px rgba(0,0,0,0.06);
        margin-bottom: var(--space-xl);
        overflow: hidden;
    }

    .coord-section-header {
        background: linear-gradient(135deg, #0453cb 0%, #5e91de 100%);
        padding: 1.25rem 1.5rem;
        display: flex; align-items: center; gap: 1rem; flex-wrap: wrap;
    }

    .coord-section-title {
        color: #fff; font-size: 1rem; font-weight: 700; margin: 0; flex: 1;
    }

    .coord-section-subtitle {
        color: rgba(255,255,255,0.8); font-size: 0.82rem; margin: 0.2rem 0 0;
    }

    .coord-kpi-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: var(--space-md);
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid rgba(0,0,0,0.05);
    }

    .coord-kpi-item {
        background: #f8fafc;
        border-radius: var(--radius-medium);
        padding: 1rem 1.25rem;
        position: relative; overflow: hidden;
    }

    .coord-kpi-item::before {
        content: '';
        position: absolute; left: 0; top: 0; bottom: 0;
        width: 3px; border-radius: 0 2px 2px 0;
    }

    .coord-kpi-item.ck-primary::before { background: #0453cb; }
    .coord-kpi-item.ck-success::before { background: #10b981; }
    .coord-kpi-item.ck-warning::before { background: #f97316; }
    .coord-kpi-item.ck-accent::before  { background: #06b6d4; }

    .coord-kpi-num { font-size: 1.8rem; font-weight: 800; line-height: 1.1; }
    .coord-kpi-item.ck-primary .coord-kpi-num { color: #0453cb; }
    .coord-kpi-item.ck-success .coord-kpi-num { color: #10b981; }
    .coord-kpi-item.ck-warning .coord-kpi-num { color: #f97316; }
    .coord-kpi-item.ck-accent  .coord-kpi-num { color: #06b6d4; }

    .coord-kpi-lbl {
        font-size: 0.78rem; font-weight: 600; color: var(--text-secondary);
        text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 0.25rem;
    }

    .coord-kpi-sub { font-size: 0.78rem; color: var(--text-secondary); margin-top: 0.3rem; }

    .coord-progress {
        height: 3px; background: rgba(0,0,0,0.08);
        border-radius: 2px; margin-top: 0.5rem; overflow: hidden;
    }

    .coord-progress-bar { height: 100%; border-radius: 2px; }
    .ck-primary .coord-progress-bar { background: #0453cb; }
    .ck-success .coord-progress-bar { background: #10b981; }

    .coord-alert-row {
        padding: 1rem 1.5rem;
        display: flex; flex-direction: column; gap: 0.5rem;
        border-bottom: 1px solid rgba(0,0,0,0.05);
    }

    .coord-alert-item {
        display: flex; align-items: center; gap: 0.75rem;
        padding: 0.75rem 1rem;
        border-radius: var(--radius-small); font-size: 0.875rem;
    }

    .coord-alert-item.ca-warning {
        background: #fff7ed; border-left: 3px solid #f97316; color: #c2410c;
    }

    .coord-alert-item.ca-danger {
        background: #fff1f2; border-left: 3px solid #e53e3e; color: #9b1c1c;
    }

    .coord-actions-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: var(--space-md);
        padding: 1.25rem 1.5rem;
    }

    .coord-action-btn {
        display: flex; flex-direction: column; align-items: center;
        gap: 0.5rem; padding: 1rem;
        border-radius: var(--radius-medium);
        border: 1.5px solid rgba(0,0,0,0.08);
        background: #fff; text-decoration: none;
        color: var(--text-primary); transition: all 0.25s ease;
        cursor: pointer; font-family: inherit; font-size: 0.875rem;
    }

    .coord-action-btn:hover {
        border-color: #0453cb; background: rgba(4,83,203,0.04);
        color: #0453cb; transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(4,83,203,0.12); text-decoration: none;
    }

    .coord-action-btn i { font-size: 1.4rem; color: #0453cb; }
    .coord-action-btn span { font-weight: 600; }
    .coord-action-btn small { color: var(--text-secondary); font-size: 0.75rem; }

    /* ── Quick Actions ───────────────────────────────────────── */
    .att-quick-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: var(--space-md);
        margin-bottom: var(--space-xl);
    }

    .att-quick-item {
        background: #fff;
        border: 1.5px solid rgba(0,0,0,0.07);
        border-radius: var(--radius-large);
        padding: 1.25rem 1rem;
        text-align: center; text-decoration: none;
        color: var(--text-primary);
        display: flex; flex-direction: column; align-items: center; gap: 0.6rem;
        transition: all 0.25s ease;
    }

    .att-quick-item:hover {
        border-color: #0453cb; background: #0453cb; color: #fff;
        transform: translateY(-3px);
        box-shadow: 0 8px 20px rgba(4,83,203,0.2); text-decoration: none;
    }

    .att-quick-icon {
        width: 52px; height: 52px; border-radius: 14px;
        background: rgba(4,83,203,0.08);
        display: flex; align-items: center; justify-content: center;
        font-size: 1.4rem; color: #0453cb; transition: all 0.25s ease;
    }

    .att-quick-item:hover .att-quick-icon { background: rgba(255,255,255,0.2); color: #fff; }
    .att-quick-title { font-weight: 700; font-size: 0.875rem; }
    .att-quick-desc  { font-size: 0.75rem; color: var(--text-secondary); transition: color 0.25s; }
    .att-quick-item:hover .att-quick-desc { color: rgba(255,255,255,0.8); }

    /* ── Chart & Classes Cards ───────────────────────────────── */
    .att-chart-card, .att-classes-card {
        background: #fff;
        border-radius: var(--radius-large);
        border: 1px solid rgba(0,0,0,0.06);
        box-shadow: 0 2px 12px rgba(0,0,0,0.06);
        overflow: hidden;
    }

    .att-card-header {
        padding: 1rem 1.5rem;
        border-bottom: 1px solid rgba(0,0,0,0.05);
        display: flex; align-items: center; justify-content: space-between;
        flex-wrap: wrap; gap: 0.5rem;
    }

    .att-card-title {
        font-size: 0.95rem; font-weight: 700; color: var(--text-primary);
        display: flex; align-items: center; gap: 0.5rem; margin: 0;
    }

    .att-card-title i { color: #0453cb; }
    .att-card-body { padding: 1.25rem 1.5rem; }

    .chart-container-premium { position: relative; height: 300px; }

    /* Classe stats */
    .classe-stats-container {
        max-height: 460px; overflow-y: auto; padding-right: 4px;
    }

    .classe-stats-container::-webkit-scrollbar { width: 4px; }
    .classe-stats-container::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 2px; }
    .classe-stats-container::-webkit-scrollbar-thumb { background: #0453cb; border-radius: 2px; }

    .classe-item {
        border-radius: var(--radius-medium);
        padding: 10px 12px; margin-bottom: 8px;
        background: #f8fafc; border: 1px solid transparent;
        transition: all 0.2s ease;
        animation: slideInUp 0.3s ease-out;
    }

    .classe-item:hover {
        background: rgba(4,83,203,0.04);
        border-color: rgba(4,83,203,0.15);
        transform: translateX(3px);
    }

    .classe-item.hidden { display: none !important; }

    .classe-name    { color: #0453cb; font-size: 0.9rem; font-weight: 700; }
    .classe-students { font-size: 0.75rem; color: var(--text-secondary); }

    .att-rate-badge {
        font-size: 0.75rem; font-weight: 700;
        padding: 0.2rem 0.5rem; border-radius: 20px; white-space: nowrap;
    }

    .att-rate-badge.rate-good   { background: #d1fae5; color: #065f46; }
    .att-rate-badge.rate-medium { background: #ffedd5; color: #9a3412; }
    .att-rate-badge.rate-poor   { background: #fee2e2; color: #991b1b; }

    .classe-mini-stats {
        display: flex; gap: 0.75rem;
        font-size: 0.75rem; font-weight: 600;
    }

    .mini-stat-p { color: #10b981; }
    .mini-stat-a { color: #e53e3e; }
    .mini-stat-r { color: #f97316; }
    .mini-stat-e { color: #06b6d4; }

    .seg-bar {
        height: 5px; border-radius: 3px; overflow: hidden;
        display: flex; background: #e5e7eb; margin-top: 6px;
    }

    .seg-bar-p { background: #10b981; }
    .seg-bar-a { background: #e53e3e; }
    .seg-bar-r { background: #f97316; }
    .seg-bar-e { background: #06b6d4; }

    .view-compact .classe-stats-details { display: none !important; }
    .view-compact .classe-stats-compact { display: flex !important; }
    .view-compact .classe-item          { padding: 6px 12px; margin-bottom: 4px; }
    .view-compact .classe-name          { font-size: 0.85rem; }

    @keyframes slideInUp {
        from { opacity: 0; transform: translateY(10px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    /* ── Activities & Summary ────────────────────────────────── */
    .att-activity-card, .att-summary-card {
        background: #fff;
        border-radius: var(--radius-large);
        border: 1px solid rgba(0,0,0,0.06);
        box-shadow: 0 2px 12px rgba(0,0,0,0.06);
        overflow: hidden;
    }

    .timeline {
        position: relative; max-height: 360px;
        overflow-y: auto; padding: 1rem;
    }

    .timeline-item { position: relative; padding-left: 32px; margin-bottom: 18px; }

    .timeline-item::before {
        content: ''; position: absolute;
        left: 9px; top: 16px; bottom: -18px;
        width: 2px; background: #e5e7eb;
    }

    .timeline-item:last-child::before { display: none; }

    .timeline-icon {
        position: absolute; left: 0; top: 0;
        width: 18px; height: 18px; border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        font-size: 8px; color: #fff;
    }

    .timeline-icon.success { background: #10b981; }
    .timeline-icon.warning { background: #f97316; }
    .timeline-icon.info    { background: #06b6d4; }
    .timeline-icon.danger  { background: #e53e3e; }

    .summary-row {
        display: flex; justify-content: space-between; align-items: center;
        padding: 0.6rem 0;
        border-bottom: 1px solid rgba(0,0,0,0.04);
        font-size: 0.875rem;
    }

    .summary-row:last-child { border-bottom: none; }
    .summary-row .lbl { color: var(--text-secondary); }
    .summary-row .val { font-weight: 700; }

    /* ── Filters ─────────────────────────────────────────────── */
    .att-filters-card {
        background: #f8fafc;
        border-radius: var(--radius-large);
        border: 1px solid rgba(0,0,0,0.06);
        padding: 1.25rem 1.5rem;
        margin-bottom: var(--space-xl);
    }

    .att-filters-card .au-select { width: 100%; }
    .att-filters-card .form-label {
        font-size: 0.78rem; font-weight: 700;
        text-transform: uppercase; letter-spacing: 0.4px;
        color: var(--text-secondary); margin-bottom: 0.3rem;
    }

    .att-filters-card .form-control,
    .att-filters-card .form-select {
        border: 1.5px solid rgba(0,0,0,0.1);
        border-radius: var(--radius-small);
        font-size: 0.875rem;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .att-filters-card .form-control:focus,
    .att-filters-card .form-select:focus {
        border-color: #0453cb;
        box-shadow: 0 0 0 3px rgba(4,83,203,0.1);
    }

    /* ── Table ───────────────────────────────────────────────── */
    .att-table-card {
        background: #fff;
        border-radius: var(--radius-large);
        border: 1px solid rgba(0,0,0,0.06);
        box-shadow: 0 2px 12px rgba(0,0,0,0.06);
        overflow: hidden;
        margin-bottom: var(--space-xl);
    }

    .att-table { width: 100%; border-collapse: collapse; }

    .att-table thead {
        background: linear-gradient(135deg, #0453cb 0%, #5e91de 100%);
    }

    .att-table thead th {
        color: rgba(255,255,255,0.92); font-weight: 600;
        font-size: 0.75rem; text-transform: uppercase;
        letter-spacing: 0.5px; padding: 0.9rem 1rem;
        border: none; white-space: nowrap;
    }

    .att-table tbody td {
        padding: 0.85rem 1rem;
        border-bottom: 1px solid rgba(0,0,0,0.04);
        vertical-align: middle; font-size: 0.875rem;
    }

    .att-table tbody tr:last-child td { border-bottom: none; }
    .att-table tbody tr:hover { background: rgba(4,83,203,0.025); }

    .att-avatar {
        width: 36px; height: 36px; border-radius: 10px;
        display: flex; align-items: center; justify-content: center;
        font-size: 0.75rem; font-weight: 700; color: #fff; flex-shrink: 0;
        overflow: hidden;
    }
    .att-avatar img {
        width: 100%; height: 100%; object-fit: cover;
    }

    .att-student-name { font-weight: 600; font-size: 0.875rem; color: var(--text-primary); }
    .att-student-id   { font-size: 0.75rem; color: var(--text-secondary); }

    .att-class-badge {
        display: inline-block;
        background: rgba(4,83,203,0.08); color: #0453cb;
        padding: 0.2rem 0.55rem; border-radius: 6px;
        font-size: 0.78rem; font-weight: 600;
    }

    .att-status-pill {
        display: inline-flex; align-items: center; gap: 0.3rem;
        padding: 0.3rem 0.7rem; border-radius: 20px;
        font-size: 0.75rem; font-weight: 700;
        text-transform: uppercase; letter-spacing: 0.3px;
    }

    .att-status-pill.sp-present { background: #d1fae5; color: #065f46; }
    .att-status-pill.sp-absent  { background: #fee2e2; color: #991b1b; }
    .att-status-pill.sp-retard  { background: #ffedd5; color: #9a3412; }
    .att-status-pill.sp-excuse  { background: #e0f2fe; color: #0369a1; }

    .att-btn-icon {
        width: 32px; height: 32px; border-radius: 8px;
        border: 1.5px solid;
        display: flex; align-items: center; justify-content: center;
        font-size: 0.75rem; transition: all 0.2s ease;
        cursor: pointer; text-decoration: none; background: #fff;
    }

    .att-btn-icon.abi-view { border-color: rgba(4,83,203,0.3); color: #0453cb; }
    .att-btn-icon.abi-view:hover { background: #0453cb; color: #fff; border-color: #0453cb; }
    .att-btn-icon.abi-edit { border-color: rgba(249,115,22,0.3); color: #f97316; }
    .att-btn-icon.abi-edit:hover { background: #f97316; color: #fff; border-color: #f97316; }

    .att-empty { padding: 3rem 1rem; text-align: center; color: var(--text-secondary); }

    .att-empty-icon {
        width: 72px; height: 72px; border-radius: 20px;
        background: rgba(4,83,203,0.06);
        display: flex; align-items: center; justify-content: center;
        font-size: 1.8rem; color: #0453cb; opacity: 0.5;
        margin: 0 auto 1rem;
    }

    /* ── Modal override ──────────────────────────────────────── */
    .modal-header {
        background: linear-gradient(135deg, #0453cb 0%, #5e91de 100%);
    }

    .modal-header .modal-title { color: #fff; font-weight: 700; }
    .modal-header .btn-close { filter: invert(1); }

    .detail-dl dt {
        font-size: 0.78rem; font-weight: 700;
        text-transform: uppercase; letter-spacing: 0.4px;
        color: var(--text-secondary);
    }

    .detail-dl dd { font-weight: 600; color: var(--text-primary); margin-bottom: 0.75rem; }

    /* ── Search wrap ─────────────────────────────────────────── */
    .att-search-wrap { position: relative; }

    .att-search-wrap input {
        padding-left: 2.25rem; font-size: 0.82rem;
        border: 1.5px solid rgba(0,0,0,0.1);
        border-radius: var(--radius-medium);
    }

    .att-search-wrap input:focus {
        border-color: #0453cb;
        box-shadow: 0 0 0 3px rgba(4,83,203,0.1);
        outline: none;
    }

    .att-search-icon {
        position: absolute; left: 0.7rem; top: 50%; transform: translateY(-50%);
        color: var(--text-secondary); font-size: 0.8rem; pointer-events: none;
    }

    .classe-pagination { border-top: 1px solid rgba(0,0,0,0.06); padding-top: 10px; margin-top: 10px; text-align: center; }
    .no-results { padding: 2rem; text-align: center; color: var(--text-secondary); }

    @media (max-width: 768px) {
        .att-kpi-grid    { grid-template-columns: repeat(2, 1fr); }
        .att-quick-grid  { grid-template-columns: repeat(2, 1fr); }
        .coord-kpi-grid  { grid-template-columns: repeat(2, 1fr); }
        .att-kpi-value   { font-size: 1.8rem; }
    }
</style>
@endpush

@section('content')
<div class="dashboard-acasi">
    <div class="main-content">

        {{-- ── Header ──────────────────────────────────────────── --}}
        <div class="dashboard-header">
            <div class="header-left">
                <h1><i class="fas fa-users-class me-2"></i>Gestion des Présences</h1>
                <p class="header-subtitle">Présences étudiantes · {{ $anneeLabel }}</p>
            </div>
            <div class="header-actions">
                <a href="{{ route('esbtp.attendances.create') }}" class="btn-acasi primary me-2">
                    <i class="fas fa-plus-circle"></i>Marquer Présences
                </a>
                <a href="{{ route('esbtp.attendances.rapport-form') }}" class="btn-acasi secondary">
                    <i class="fas fa-chart-bar"></i>Générer Rapport
                </a>
            </div>
        </div>

        {{-- ── KPI Cards ────────────────────────────────────────── --}}
        @php
            $total = $stats['total'] ?? 0;
            $pPct  = $total > 0 ? round(($stats['total_present_with_retards'] ?? 0) / $total * 100, 1) : 0;
            $aPct  = $total > 0 ? round(($stats['absent']  ?? 0) / $total * 100, 1) : 0;
            $rPct  = $total > 0 ? round(($stats['retard']  ?? 0) / $total * 100, 1) : 0;
            $ePct  = $total > 0 ? round(($stats['excuse']  ?? 0) / $total * 100, 1) : 0;
        @endphp

        <div class="att-kpi-grid">
            <div class="att-kpi-card kpi-green">
                <div class="att-kpi-icon"><i class="fas fa-check-circle"></i></div>
                <div class="att-kpi-label">Présences</div>
                <div class="att-kpi-value">{{ $stats['total_present_with_retards'] ?? 0 }}</div>
                <div class="att-kpi-meta">
                    <i class="fas fa-percentage" style="font-size:.7rem;"></i>{{ $pPct }}% du total
                    @if(($stats['retard'] ?? 0) > 0)&nbsp;·&nbsp;<small>dont {{ $stats['retard'] }} retard(s)</small>@endif
                </div>
                <div class="att-kpi-bar"><div class="att-kpi-bar-fill" style="width:{{ $pPct }}%"></div></div>
            </div>

            <div class="att-kpi-card kpi-red">
                <div class="att-kpi-icon"><i class="fas fa-times-circle"></i></div>
                <div class="att-kpi-label">Absences</div>
                <div class="att-kpi-value">{{ $stats['absent'] ?? 0 }}</div>
                <div class="att-kpi-meta">
                    <i class="fas fa-percentage" style="font-size:.7rem;"></i>{{ $aPct }}% du total
                </div>
                <div class="att-kpi-bar"><div class="att-kpi-bar-fill" style="width:{{ $aPct }}%"></div></div>
            </div>

            <div class="att-kpi-card kpi-orange">
                <div class="att-kpi-icon"><i class="fas fa-clock"></i></div>
                <div class="att-kpi-label">Retards inclus</div>
                <div class="att-kpi-value">{{ $stats['retard'] ?? 0 }}</div>
                <div class="att-kpi-meta">
                    <i class="fas fa-percentage" style="font-size:.7rem;"></i>{{ $rPct }}% du total
                </div>
                <div class="att-kpi-bar"><div class="att-kpi-bar-fill" style="width:{{ $rPct }}%"></div></div>
            </div>

            <div class="att-kpi-card kpi-blue">
                <div class="att-kpi-icon"><i class="fas fa-notes-medical"></i></div>
                <div class="att-kpi-label">Excusés</div>
                <div class="att-kpi-value">{{ $stats['excuse'] ?? 0 }}</div>
                <div class="att-kpi-meta">
                    <i class="fas fa-percentage" style="font-size:.7rem;"></i>{{ $ePct }}% du total
                </div>
                <div class="att-kpi-bar"><div class="att-kpi-bar-fill" style="width:{{ $ePct }}%"></div></div>
            </div>
        </div>

        {{-- ── Filtres ──────────────────────────────────────────── --}}
        <noscript><style>
            .att-filters-card .au-select-trigger { display: none; }
            .att-filters-card .au-select-native { position: static; width: 100%; height: auto; opacity: 1; pointer-events: auto; clip: auto; }
        </style></noscript>
        <div class="att-filters-card">

            <form id="att-query" action="{{ route('esbtp.attendances.index') }}" method="GET">
                <div class="row g-3">
                    <div class="col-md-2 col-sm-4 col-6">
                        <label for="classe_id" class="form-label">Classe</label>
                        <x-au-select :native-fallback="true" id="classe_id" name="classe_id" label="Classe"
                            placeholder="Toutes les classes" :value="request('classe_id')" :searchable="true"
                            :options="$classes->pluck('name', 'id')" />
                    </div>
                    <div class="col-md-2 col-sm-4 col-6">
                        <label for="matiere_id" class="form-label">Matière</label>
                        <x-au-select :native-fallback="true" id="matiere_id" name="matiere_id" label="Matière"
                            placeholder="Toutes les matières" :value="request('matiere_id')" :searchable="true"
                            :options="$matieres->pluck('name', 'id')" />
                    </div>
                    <div class="col-md-2 col-sm-4 col-6">
                        <label for="etudiant_id" class="form-label">Étudiant</label>
                        <x-au-select :native-fallback="true" id="etudiant_id" name="etudiant_id" label="Étudiant"
                            placeholder="Tous les étudiants" :value="request('etudiant_id')" :searchable="true"
                            :options="$etudiants->pluck('nom_complet', 'id')" />
                    </div>
                    <div class="col-md-2 col-sm-4 col-6">
                        <label for="date_debut" class="form-label">Date début</label>
                        <input type="date" class="form-control form-control-sm" id="date_debut" name="date_debut" value="{{ request('date_debut') }}">
                    </div>
                    <div class="col-md-2 col-sm-4 col-6">
                        <label for="date_fin" class="form-label">Date fin</label>
                        <input type="date" class="form-control form-control-sm" id="date_fin" name="date_fin" value="{{ request('date_fin') }}">
                    </div>
                    <div class="col-md-2 col-sm-4 col-6">
                        <label for="statut" class="form-label">Statut</label>
                        <x-au-select :native-fallback="true" id="statut" name="statut" label="Statut"
                            placeholder="Tous les statuts" :value="request('statut') === 'late' ? 'retard' : request('statut')"
                            :options="['present' => 'Présent', 'absent' => 'Absent', 'retard' => 'Retard', 'excuse' => 'Excusé']" />
                    </div>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:1rem;">
                    <button type="submit" class="btn-acasi primary">
                        <i class="fas fa-search"></i>Filtrer
                    </button>
                    <a href="{{ route('esbtp.attendances.index') }}" class="btn-acasi secondary" data-att-reset>
                        <i class="fas fa-redo"></i>Réinitialiser
                    </a>
                    <a href="#att-analysis" class="btn-acasi secondary">Suivi et statistiques</a>
                </div>
                <div role="status" data-att-status></div>
            </form>
        </div>

        {{-- ── Table ────────────────────────────────────────────── --}}
        <div class="att-table-card">
            <div class="att-card-header">
                <h6 class="att-card-title">
                    <i class="fas fa-table"></i>Liste des Présences
                </h6>
                <span style="background:rgba(4,83,203,.08);color:#0453cb;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700;">
                    {{ $attendances->total() }} enregistrements
                </span>
            </div>
            <div class="table-responsive">
                <table class="att-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Étudiant</th>
                            <th>Classe</th>
                            <th>Matière</th>
                            <th>Statut</th>
                            <th>Enseignant</th>
                            <th style="text-align:center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="att-tbody">
                        @forelse($attendances as $attendance)
                        @include('esbtp.attendances._ligne')
                        @empty
                        <tr>
                            <td colspan="7">
                                <div class="att-empty">
                                    <div class="att-empty-icon"><i class="fas fa-user-times"></i></div>
                                    <p style="font-weight:700;color:var(--text-primary);">Aucune présence à afficher</p>
                                    <p style="font-size:.82rem;">Vérifiez la période et les filtres sélectionnés.</p>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-liste-infinie :paginateur="$attendances" cible="#att-tbody" libelle="présences" />
        </div>

        <div id="att-analysis" tabindex="-1"></div>
        {{-- ── Section Coordinateur ────────────────────────────── --}}
        @if(auth()->user() && auth()->user()->can('identity.coordinate') && $coordinatorStats)
        <div class="coord-section">
            <div class="coord-section-header">
                <div>
                    <p class="coord-section-title">
                        <i class="fas fa-chalkboard-teacher me-2"></i>Suivi des Émargements Enseignants — Aujourd'hui
                    </p>
                    <p class="coord-section-subtitle">Supervision en temps réel de l'activité pédagogique</p>
                </div>
                @if($unreadNotifications > 0)
                <a href="{{ route('notifications.index') }}" class="btn-acasi warning btn-sm">
                    <i class="fas fa-bell"></i>{{ $unreadNotifications }} notifications
                </a>
                @endif
            </div>

            <div class="coord-kpi-grid">
                <div class="coord-kpi-item ck-primary">
                    <div class="coord-kpi-lbl">Émargements</div>
                    <div class="coord-kpi-num">{{ $coordinatorStats['teacher_attendances_today'] ?? 0 }}</div>
                    <div class="coord-kpi-sub">sur {{ $coordinatorStats['scheduled_courses_today'] ?? 0 }} cours prévus</div>
                    <div class="coord-progress">
                        <div class="coord-progress-bar" style="width:{{ $coordinatorStats['teacher_attendance_rate'] ?? 0 }}%"></div>
                    </div>
                </div>

                <div class="coord-kpi-item ck-success">
                    <div class="coord-kpi-lbl">Appels Terminés</div>
                    <div class="coord-kpi-num">{{ $coordinatorStats['roll_calls_completed_today'] ?? 0 }}</div>
                    <div class="coord-kpi-sub">{{ $coordinatorStats['students_present_today'] ?? 0 }} présences enregistrées</div>
                    <div class="coord-progress">
                        <div class="coord-progress-bar" style="width:{{ $coordinatorStats['roll_call_completion_rate'] ?? 0 }}%"></div>
                    </div>
                </div>

                <div class="coord-kpi-item ck-warning">
                    <div class="coord-kpi-lbl">Retards Détectés</div>
                    <div class="coord-kpi-num">{{ $coordinatorStats['delays_today'] ?? 0 }}</div>
                    <div class="coord-kpi-sub">
                        @if(($coordinatorStats['delays_today'] ?? 0) > 0)
                            <span style="color:#f97316;">⚠ Attention requise</span>
                        @else
                            Aucun retard ce jour
                        @endif
                    </div>
                </div>

                <div class="coord-kpi-item ck-accent">
                    <div class="coord-kpi-lbl">Cours Clôturés</div>
                    <div class="coord-kpi-num">{{ $coordinatorStats['courses_closed_today'] ?? 0 }}</div>
                    <div class="coord-kpi-sub">séances terminées</div>
                </div>
            </div>

            @if(($coordinatorStats['delays_today'] ?? 0) > 0 || ($coordinatorStats['high_absence_classes'] ?? 0) > 0)
            <div class="coord-alert-row">
                <div style="font-size:.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--text-secondary);margin-bottom:.25rem;">
                    <i class="fas fa-bell me-1"></i>Alertes du jour
                </div>
                @if(($coordinatorStats['delays_today'] ?? 0) > 0)
                <div class="coord-alert-item ca-warning">
                    <i class="fas fa-exclamation-triangle"></i>
                    <div>
                        <strong>{{ $coordinatorStats['delays_today'] }} retard(s) d'émargement</strong>
                        <div style="font-size:.8rem;opacity:.85;">Des enseignants n'ont pas émargé à temps</div>
                    </div>
                </div>
                @endif
                @if(($coordinatorStats['high_absence_classes'] ?? 0) > 0)
                <div class="coord-alert-item ca-danger">
                    <i class="fas fa-users-slash"></i>
                    <div>
                        <strong>{{ $coordinatorStats['high_absence_classes'] }} classe(s) avec forte absentéisme</strong>
                        <div style="font-size:.8rem;opacity:.85;">Plus de 30% d'absences détectées</div>
                    </div>
                </div>
                @endif
            </div>
            @endif

            <div class="coord-actions-grid">
                <a href="{{ route('esbtp.teacher-attendance.report') }}" class="coord-action-btn">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <span>Émargements</span>
                    <small>Voir tous les enseignants</small>
                </a>
                <a href="{{ route('notifications.index') }}" class="coord-action-btn">
                    <i class="fas fa-bell"></i>
                    <span>Notifications</span>
                    <small>{{ $unreadNotifications ?? 0 }} non lues</small>
                </a>
                <button class="coord-action-btn" onclick="generateDailyReport(event)">
                    <i class="fas fa-chart-line"></i>
                    <span>Rapport du Jour</span>
                    <small>Générer le récap</small>
                </button>
                <button class="coord-action-btn" onclick="refreshData()">
                    <i class="fas fa-sync-alt"></i>
                    <span>Actualiser</span>
                    <small>Données en temps réel</small>
                </button>
            </div>
        </div>
        @endif

        {{-- ── Quick Actions ────────────────────────────────────── --}}
        <div class="att-quick-grid">
            <a href="{{ route('esbtp.attendances.create') }}" class="att-quick-item">
                <div class="att-quick-icon"><i class="fas fa-plus-circle"></i></div>
                <div class="att-quick-title">Marquer Présences</div>
                <div class="att-quick-desc">Enregistrer les présences</div>
            </a>
            <a href="{{ route('esbtp.attendances.rapport-form') }}" class="att-quick-item">
                <div class="att-quick-icon"><i class="fas fa-chart-bar"></i></div>
                <div class="att-quick-title">Générer Rapport</div>
                <div class="att-quick-desc">Analyser les données</div>
            </a>
            <a href="#" class="att-quick-item" onclick="exportData()">
                <div class="att-quick-icon"><i class="fas fa-file-export"></i></div>
                <div class="att-quick-title">Exporter Données</div>
                <div class="att-quick-desc">CSV, Excel, PDF</div>
            </a>
            <a href="#" class="att-quick-item" onclick="showStatistics()">
                <div class="att-quick-icon"><i class="fas fa-analytics"></i></div>
                <div class="att-quick-title">Statistiques</div>
                <div class="att-quick-desc">Analyse approfondie</div>
            </a>
        </div>

        {{-- ── Chart + Classes Stats ─────────────────────────────── --}}
        <div class="row g-3 mb-4">
            <div class="col-lg-8">
                <div class="att-chart-card h-100">
                    <div class="att-card-header">
                        <h6 class="att-card-title">
                            <i class="fas fa-chart-line"></i>Établissement · 7 derniers jours, hors filtres
                        </h6>
                        <div style="display:flex;gap:.75rem;font-size:.75rem;flex-wrap:wrap;color:var(--text-secondary);">
                            <span style="display:flex;align-items:center;gap:.3rem;"><span style="width:10px;height:3px;background:#10b981;border-radius:2px;display:inline-block;"></span>Présences</span>
                            <span style="display:flex;align-items:center;gap:.3rem;"><span style="width:10px;height:3px;background:#e53e3e;border-radius:2px;display:inline-block;"></span>Absences</span>
                            <span style="display:flex;align-items:center;gap:.3rem;"><span style="width:10px;height:3px;background:#f97316;border-radius:2px;display:inline-block;"></span>Retards</span>
                            <span style="display:flex;align-items:center;gap:.3rem;"><span style="width:10px;height:3px;background:#06b6d4;border-radius:2px;display:inline-block;"></span>Excusés</span>
                        </div>
                    </div>
                    <div class="att-card-body">
                        <div class="chart-container-premium">
                            <canvas id="attendanceChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="att-classes-card h-100">
                    <div class="att-card-header">
                        <h6 class="att-card-title">
                            <i class="fas fa-graduation-cap"></i>Présences par Classe
                        </h6>
                        <div style="display:flex;align-items:center;gap:.5rem;">
                            <small style="color:var(--text-secondary);">{{ count($classeStats ?? []) }} classes</small>
                            <div class="btn-group btn-group-sm" role="group">
                                <button type="button" class="btn btn-outline-secondary" id="compactViewBtn" title="Vue compacte" style="padding:3px 7px;font-size:.75rem;">
                                    <i class="fas fa-th-list"></i>
                                </button>
                                <button type="button" class="btn btn-outline-secondary active" id="detailedViewBtn" title="Vue détaillée" style="padding:3px 7px;font-size:.75rem;">
                                    <i class="fas fa-th-large"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="att-card-body">
                        @if(isset($classeStats) && count($classeStats) > 5)
                        <div class="att-search-wrap mb-3">
                            <i class="fas fa-search att-search-icon"></i>
                            <input type="text" class="form-control form-control-sm" id="classSearchInput" placeholder="Rechercher une classe... (Ctrl+K)">
                        </div>
                        @endif

                        @if(isset($classeStats) && count($classeStats) > 0)
                        <div class="classe-stats-container" id="classeStatsContainer">
                            <div class="classe-stats-content" id="classeStatsContent">
                                @foreach($classeStats as $index => $classe)
                                @php
                                    $classTotal = $classe['total_attendance'] ?? 1;
                                    $classP = $classe['total_present_with_retards'] ?? ($classe['present'] + $classe['retard']);
                                    $classA = $classe['absent']  ?? 0;
                                    $classR = $classe['retard']  ?? 0;
                                    $classE = $classe['excuse']  ?? 0;
                                    $rate   = $classe['attendance_rate'] ?? 0;
                                    $rateClass = $rate >= 75 ? 'rate-good' : ($rate >= 50 ? 'rate-medium' : 'rate-poor');
                                @endphp
                                <div class="classe-item" data-classe-name="{{ strtolower($classe['name']) }}" data-index="{{ $index }}">
                                    <div class="d-flex justify-content-between align-items-start mb-1">
                                        <div>
                                            <div class="classe-name">{{ $classe['name'] }}</div>
                                            <div class="classe-students">{{ $classe['total_students'] }} étudiants</div>
                                        </div>
                                        <span class="att-rate-badge {{ $rateClass }}">{{ $rate }}%</span>
                                    </div>

                                    <div class="classe-mini-stats classe-stats-details mb-1">
                                        <span class="mini-stat-p"><i class="fas fa-check me-1"></i>{{ $classP }}</span>
                                        <span class="mini-stat-a"><i class="fas fa-times me-1"></i>{{ $classA }}</span>
                                        <span class="mini-stat-r"><i class="fas fa-clock me-1"></i>{{ $classR }}</span>
                                        <span class="mini-stat-e"><i class="fas fa-file-medical me-1"></i>{{ $classE }}</span>
                                    </div>

                                    <div class="classe-stats-compact d-none">
                                        <div style="display:flex;gap:.5rem;font-size:.72rem;">
                                            <span class="mini-stat-p">{{ $classP }}P</span>
                                            <span class="mini-stat-a">{{ $classA }}A</span>
                                            <span class="mini-stat-e">{{ $classE }}E</span>
                                        </div>
                                    </div>

                                    <div class="seg-bar">
                                        @if($classTotal > 0)
                                            <div class="seg-bar-p" style="width:{{ ($classP / $classTotal) * 100 }}%"></div>
                                            <div class="seg-bar-r" style="width:{{ ($classR / $classTotal) * 100 }}%"></div>
                                            <div class="seg-bar-e" style="width:{{ ($classE / $classTotal) * 100 }}%"></div>
                                            <div class="seg-bar-a" style="width:{{ ($classA / $classTotal) * 100 }}%"></div>
                                        @endif
                                    </div>
                                </div>
                                @endforeach
                            </div>

                            @if(count($classeStats) > 10)
                            <div class="classe-pagination" id="classePagination">
                                <button class="btn btn-sm btn-outline-primary" id="loadMoreClassesBtn">
                                    <i class="fas fa-chevron-down me-1"></i>Voir plus de classes
                                </button>
                            </div>
                            @endif

                            <div class="no-results d-none" id="noSearchResults">
                                <i class="fas fa-search fa-2x mb-2 d-block" style="opacity:.3;color:#0453cb;"></i>
                                <p style="font-size:.875rem;">Aucune classe trouvée</p>
                            </div>
                        </div>
                        @else
                        <div class="att-empty">
                            <div class="att-empty-icon"><i class="fas fa-chart-pie"></i></div>
                            <p style="font-weight:700;">Aucune donnée de présence</p>
                            <p style="font-size:.82rem;">Les statistiques apparaîtront une fois les présences enregistrées</p>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- ── Activités & Résumé (Coordinateur) ───────────────── --}}
        @if(auth()->user() && auth()->user()->can('identity.coordinate') && $coordinatorStats)
        <div class="row g-3 mb-4">
            <div class="col-xl-8">
                <div class="att-activity-card h-100">
                    <div class="att-card-header">
                        <h6 class="att-card-title"><i class="fas fa-history"></i>Activités Récentes</h6>
                        <small style="color:var(--text-secondary);">Dernières 24h</small>
                    </div>
                    <div class="timeline" id="recent-activities">
                        <div style="text-align:center;padding:2rem;color:var(--text-secondary);">
                            <div class="spinner-border spinner-border-sm text-primary me-2" role="status">
                                <span class="visually-hidden">Chargement...</span>
                            </div>
                            Chargement des activités récentes...
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="att-summary-card h-100">
                    <div class="att-card-header">
                        <h6 class="att-card-title"><i class="fas fa-calendar-check"></i>Résumé du Jour</h6>
                    </div>
                    <div class="att-card-body">
                        <div class="summary-row">
                            <span class="lbl">Cours prévus</span>
                            <span class="val">{{ $coordinatorStats['scheduled_courses_today'] ?? 0 }}</span>
                        </div>
                        <div class="summary-row">
                            <span class="lbl">Émargements</span>
                            <span class="val" style="color:#0453cb;">{{ $coordinatorStats['teacher_attendances_today'] ?? 0 }}</span>
                        </div>
                        <div class="summary-row">
                            <span class="lbl">Taux émargement</span>
                            <span class="val" style="color:#10b981;">{{ $coordinatorStats['teacher_attendance_rate'] ?? 0 }}%</span>
                        </div>
                        <div class="summary-row">
                            <span class="lbl">Appels terminés</span>
                            <span class="val" style="color:#06b6d4;">{{ $coordinatorStats['roll_calls_completed_today'] ?? 0 }}</span>
                        </div>
                        <div class="summary-row">
                            <span class="lbl">Présences enregistrées</span>
                            <span class="val" style="color:#10b981;">{{ $coordinatorStats['students_present_today'] ?? 0 }}</span>
                        </div>
                        <div class="summary-row">
                            <span class="lbl">Cours clôturés</span>
                            <span class="val">{{ $coordinatorStats['courses_closed_today'] ?? 0 }}</span>
                        </div>
                        @if(($coordinatorStats['delays_today'] ?? 0) > 0)
                        <div style="margin-top:.75rem;padding:.6rem .75rem;background:#fff7ed;border-radius:var(--radius-small);border-left:3px solid #f97316;font-size:.82rem;color:#c2410c;">
                            <strong>{{ $coordinatorStats['delays_today'] }} retard(s)</strong> détecté(s)
                        </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
        @endif


    </div>
</div>

@endsection

@push('scripts')
<script>
(() => {
    let pending;
    async function refresh(url, form) {
        pending?.abort();
        const current = pending = new AbortController();
        const initial = new URLSearchParams(new FormData(form)).toString();
        const status = form.querySelector('[data-att-status]');
        status.textContent = 'Chargement des présences…';
        form.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, { signal: current.signal, headers: { Accept: 'text/html' } });
            if (!response.ok || response.redirected) throw new Error();
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (pending !== current) return;
            if (new URLSearchParams(new FormData(form)).toString() !== initial) {
                status.textContent = 'Filtres modifiés. Relancez la recherche.';
                return;
            }
            const parts = ['.att-kpi-grid', '.att-filters-card', '.att-table-card']
                .map(selector => [document.querySelector(selector), page.querySelector(selector)]);
            if (parts.some(([old, next]) => !old || !next)) throw new Error();
            parts.forEach(([old, next]) => old.replaceWith(next));
            history.replaceState(null, '', url);
            document.querySelector('#att-query button[type="submit"]').focus({ preventScroll: true });
        } catch {
            if (pending === current) status.textContent = 'Liste inchangée. Le chargement a échoué. Réessayez.';
        } finally {
            if (pending === current) form.removeAttribute('aria-busy');
        }
    }
    document.addEventListener('submit', event => {
        const form = event.target;
        if (form.id !== 'att-query') return;
        event.preventDefault();
        const url = new URL(form.action);
        url.search = new URLSearchParams(new FormData(form));
        refresh(url, form);
    });
    document.addEventListener('click', event => {
        const reset = event.target.closest('[data-att-reset]');
        if (!reset || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        refresh(reset.href, reset.closest('form'));
    });
})();
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.5.1/dist/chart.umd.min.js"></script>
<script>
// Graphique des tendances
const ctx = document.getElementById('attendanceChart').getContext('2d');
const attendanceChart = new Chart(ctx, {
    type: 'line',
    data: {
        labels: {!! json_encode(array_map(function($date) {
            return \Carbon\Carbon::parse($date)->format('d/m');
        }, array_keys($statsParStatus ?? []))) !!},
        datasets: [{
            label: 'Présences',
            data: {!! json_encode(array_column($statsParStatus ?? [], 'present_with_retards')) !!},
            borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,.08)',
            borderWidth: 2.5, fill: true, tension: 0.4,
            pointBackgroundColor: '#10b981', pointRadius: 4, pointHoverRadius: 6
        }, {
            label: 'Absences',
            data: {!! json_encode(array_column($statsParStatus ?? [], 'absent')) !!},
            borderColor: '#e53e3e', backgroundColor: 'rgba(229,62,62,.08)',
            borderWidth: 2.5, fill: true, tension: 0.4,
            pointBackgroundColor: '#e53e3e', pointRadius: 4, pointHoverRadius: 6
        }, {
            label: 'Retards',
            data: {!! json_encode(array_column($statsParStatus ?? [], 'retard')) !!},
            borderColor: '#f97316', backgroundColor: 'rgba(249,115,22,.08)',
            borderWidth: 2.5, fill: true, tension: 0.4,
            pointBackgroundColor: '#f97316', pointRadius: 4, pointHoverRadius: 6
        }, {
            label: 'Excusés',
            data: {!! json_encode(array_column($statsParStatus ?? [], 'excuse')) !!},
            borderColor: '#06b6d4', backgroundColor: 'rgba(6,182,212,.08)',
            borderWidth: 2.5, fill: true, tension: 0.4,
            pointBackgroundColor: '#06b6d4', pointRadius: 4, pointHoverRadius: 6
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#1e293b', titleColor: '#fff',
                bodyColor: 'rgba(255,255,255,.8)', padding: 12, cornerRadius: 8
            }
        },
        scales: {
            y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,.05)' }, ticks: { font: { size: 11 } } },
            x: { grid: { display: false }, ticks: { font: { size: 11 } } }
        }
    }
});

function exportData()     { alert('Fonction d\'export en cours de développement'); }
function showStatistics() { alert('Page de statistiques détaillées en cours de développement'); }

@if(auth()->user() && auth()->user()->can('identity.coordinate') && $coordinatorStats)
function refreshData() { location.reload(); }

function generateDailyReport(event) {
    const btn = event.target.closest('.coord-action-btn');
    const orig = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin" style="font-size:1.4rem;color:#0453cb;"></i><span>Génération...</span><small></small>';
    btn.disabled = true;

    fetch('{{ route("coordinateur.daily-report") ?? "#" }}', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({ date: new Date().toISOString().split('T')[0] })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) showDailyReportModal(data.report);
        else alert('Erreur: ' + (data.error || 'Erreur inconnue'));
    })
    .catch(() => alert('Erreur de connexion'))
    .finally(() => { btn.innerHTML = orig; btn.disabled = false; });
}

function showDailyReportModal(report) {
    alert('Rapport du ' + report.date + ':\n\nCours prévus: ' + report.summary.cours_prevus +
          '\nÉmargements: ' + report.summary.emargements_effectues +
          '\nTaux: ' + report.summary.taux_emargement +
          '\nAppels terminés: ' + report.summary.appels_termines);
}

document.addEventListener('DOMContentLoaded', function() {
    loadRecentActivities();
    let activitiesTimer = setInterval(loadRecentActivities, 300000);
    document.addEventListener('visibilitychange', function() {
        if (document.hidden) {
            clearInterval(activitiesTimer);
        } else {
            activitiesTimer = setInterval(loadRecentActivities, 300000);
        }
    });
});

function loadRecentActivities() {
    const el = document.getElementById('recent-activities');
    if (!el) return;

    fetch('{{ route("coordinateur.recent-activities") ?? "#" }}?limit=10', {
        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success && data.activities) {
            if (!data.activities.length) {
                el.innerHTML = '<div style="text-align:center;padding:2rem;color:var(--text-secondary);"><i class="fas fa-history fa-2x mb-2 d-block" style="opacity:.3;"></i><p style="font-size:.875rem;">Aucune activité récente</p></div>';
            } else {
                el.innerHTML = data.activities.map(a => `
                    <div class="timeline-item">
                        <div class="timeline-icon ${a.type}"><i class="fas fa-${a.icon}"></i></div>
                        <div class="timeline-content">
                            <h6 class="mb-1" style="font-size:.875rem;">${a.title}</h6>
                            <p class="text-muted mb-1" style="font-size:.8rem;">${a.description}</p>
                            <small class="text-muted">${a.time}</small>
                        </div>
                    </div>`).join('');
            }
        } else {
            el.innerHTML = '<div style="text-align:center;padding:2rem;color:#e53e3e;"><i class="fas fa-exclamation-triangle fa-2x mb-2 d-block"></i><p style="font-size:.875rem;">Erreur de chargement</p></div>';
        }
    })
    .catch(() => {
        el.innerHTML = '<div style="text-align:center;padding:2rem;color:#f97316;"><i class="fas fa-wifi fa-2x mb-2 d-block"></i><p style="font-size:.875rem;">Impossible de charger les activités</p><button class="btn btn-sm btn-outline-primary mt-2" onclick="loadRecentActivities()">Réessayer</button></div>';
    });
}
@endif

// Gestion des stats par classe
document.addEventListener('DOMContentLoaded', function() {
    const compactViewBtn       = document.getElementById('compactViewBtn');
    const detailedViewBtn      = document.getElementById('detailedViewBtn');
    const classSearchInput     = document.getElementById('classSearchInput');
    const classeStatsContainer = document.getElementById('classeStatsContainer');
    const classeStatsContent   = document.getElementById('classeStatsContent');
    const loadMoreBtn          = document.getElementById('loadMoreClassesBtn');
    const noSearchResults      = document.getElementById('noSearchResults');

    let currentView = 'detailed';
    let visibleItemsCount = 10;
    let allItems = [];
    let filteredItems = [];

    if (classeStatsContent) {
        allItems = Array.from(classeStatsContent.querySelectorAll('.classe-item'));
        filteredItems = [...allItems];
        initializePagination();
    }

    if (compactViewBtn && detailedViewBtn) {
        compactViewBtn.addEventListener('click', switchToCompactView);
        detailedViewBtn.addEventListener('click', switchToDetailedView);
    }

    if (classSearchInput) {
        classSearchInput.addEventListener('input', function() { filterClasses(this.value.toLowerCase().trim()); });
        classSearchInput.addEventListener('keypress', function(e) { if (e.key === 'Enter') e.preventDefault(); });
    }

    if (loadMoreBtn) loadMoreBtn.addEventListener('click', showMoreClasses);

    function switchToCompactView() {
        currentView = 'compact';
        compactViewBtn.classList.add('active'); detailedViewBtn.classList.remove('active');
        if (classeStatsContainer) classeStatsContainer.classList.add('view-compact');
        visibleItemsCount = Math.min(20, filteredItems.length);
        updateVisibility(); animateViewChange();
    }

    function switchToDetailedView() {
        currentView = 'detailed';
        detailedViewBtn.classList.add('active'); compactViewBtn.classList.remove('active');
        if (classeStatsContainer) classeStatsContainer.classList.remove('view-compact');
        visibleItemsCount = Math.min(10, filteredItems.length);
        updateVisibility(); animateViewChange();
    }

    function filterClasses(searchTerm) {
        filteredItems = searchTerm
            ? allItems.filter(item => {
                const el = item.querySelector('.classe-name');
                return (item.dataset.classeName || '').includes(searchTerm) ||
                       (el ? el.textContent.toLowerCase() : '').includes(searchTerm);
              })
            : [...allItems];

        visibleItemsCount = currentView === 'compact' ? 20 : 10;
        updateVisibility();

        if (filteredItems.length === 0 && searchTerm) showNoResults();
        else hideNoResults();

        if (classeStatsContainer) classeStatsContainer.scrollTop = 0;
    }

    function showMoreClasses() {
        const inc = currentView === 'compact' ? 20 : 10;
        visibleItemsCount = Math.min(visibleItemsCount + inc, filteredItems.length);
        updateVisibility();
        filteredItems.slice(visibleItemsCount - inc, visibleItemsCount).forEach((item, i) => {
            setTimeout(() => { item.style.animation = 'slideInUp 0.3s ease-out'; }, i * 50);
        });
    }

    function updateVisibility() {
        allItems.forEach(item => item.classList.add('hidden'));
        filteredItems.slice(0, visibleItemsCount).forEach(item => item.classList.remove('hidden'));
        if (loadMoreBtn) {
            if (visibleItemsCount < filteredItems.length) {
                loadMoreBtn.style.display = 'block';
                loadMoreBtn.innerHTML = `<i class="fas fa-chevron-down me-1"></i>Voir plus (${filteredItems.length - visibleItemsCount} restantes)`;
            } else {
                loadMoreBtn.style.display = 'none';
            }
        }
    }

    function initializePagination() {
        visibleItemsCount = Math.min(currentView === 'compact' ? 20 : 10, filteredItems.length);
        updateVisibility();
    }

    function showNoResults() {
        if (noSearchResults) noSearchResults.classList.remove('d-none');
        if (loadMoreBtn) loadMoreBtn.style.display = 'none';
    }

    function hideNoResults() {
        if (noSearchResults) noSearchResults.classList.add('d-none');
    }

    function animateViewChange() {
        filteredItems.slice(0, visibleItemsCount).forEach((item, i) => {
            item.style.animation = 'none';
            setTimeout(() => { item.style.animation = 'slideInUp 0.3s ease-out'; }, i * 20);
        });
    }

    let resizeTimer;
    window.addEventListener('resize', function() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            if (window.innerWidth < 768) {
                visibleItemsCount = Math.min(currentView === 'detailed' ? 8 : 15, filteredItems.length);
                updateVisibility();
            }
        }, 250);
    });

    document.addEventListener('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
            e.preventDefault();
            if (classSearchInput) { classSearchInput.focus(); classSearchInput.select(); }
        }
    });
});
</script>
@endpush
