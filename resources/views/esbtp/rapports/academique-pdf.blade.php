@if($kind === 'trimestre')
    @component('esbtp.rapports.entete-semestre', ['title' => $title, 'report' => $report, 'school' => $school ?? []])
        @include('esbtp.rapports.semestre-pdf')
    @endcomponent
@else
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11pt; color: #1f2937; }
        h1 { font-size: 18pt; margin: 0 0 6px; color: #0453cb; }
        .meta { color: #64748b; font-size: 9pt; margin-bottom: 18px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #d1d5db; padding: 8px 10px; text-align: left; }
        th { background: #0453cb; color: #fff; width: 60%; }
        td { font-weight: 700; }
        .note { margin-top: 18px; font-size: 9pt; color: #64748b; }
        .rp-detail { font-size: 9pt; } h2 { font-size: 12pt; color: #0453cb; page-break-after: avoid; }
        .rp-table th { width: auto; } .rp-table td, .rp-table th { padding: 4px; } tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <div class="meta">
        {{ $school['name'] ?? 'KLASSCI' }}
        @if(!empty($report['annee'])) · Année {{ $report['annee'] }} @endif
        · Généré le {{ now()->format('d/m/Y') }}
    </div>
    @if($report['annee_id'])
    <table>
        <tr><th>Inscriptions validées</th><td>{{ $report['inscrits_valides'] }}</td></tr>
        <tr><th>Classes</th><td>{{ $report['classes'] }}</td></tr>
        <tr><th>Enseignants</th><td>{{ $report['enseignants'] }}</td></tr>
        <tr><th>Classes sans planning annuel</th><td>{{ $report['edt_manquants'] }}</td></tr>
        @if($report['avec_solde'])
        <tr><th>Étudiants avec solde restant</th><td>{{ $report['etudiants_non_soldes'] ?? 'Indisponible' }}</td></tr>
        @endif
        <tr><th>Évaluations sans saisie</th><td>{{ $report['notes_manquantes'] }}</td></tr>
    </table>
    @endif
    @include('esbtp.rapports.rapprochement')
    <p class="note">Ce rapport est pédagogique. Il affiche des effectifs, jamais de montants.</p>
</body>
</html>

@endif
