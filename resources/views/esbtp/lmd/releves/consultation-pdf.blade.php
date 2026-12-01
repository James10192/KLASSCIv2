@php
    $fmt = fn ($n) => $n === null ? '—' : number_format((float) $n, 2, ',', ' ');
    $theme = \App\Helpers\SettingsHelper::getPdfSettings();
@endphp
<x-pdf-document title="Relevé de notes LMD" subtitle="Document de consultation — non officiel"
    :filters="['Classe' => $payload['classe'], 'Année' => $payload['annee'], 'Semestres' => implode(', ', $payload['semestres'])]">
    <style>
        .lrc-page { page-break-before: always; }
        .lrc-page:first-child { page-break-before: auto; }
        .lrc-period { page-break-after: avoid; font-weight:bold; color: {{ $theme['primary_color'] }}; margin-top: 12px; }
        .lrc-table { width:100%; border-collapse:collapse; table-layout:fixed; }
        .lrc-table thead { display:table-header-group; }
        .lrc-table th, .lrc-table td { border: .5pt solid #cbd5e1; padding:3px; font-size:9px; overflow-wrap:break-word; }
        .lrc-table th { background: {{ $theme['header_bg_color'] }}; color: {{ $theme['header_text_on_bg'] }}; }
        .lrc-ue { font-weight:bold; background:#f1f5f9; }
        .lrc-meta { font-size:10px; }
    </style>
    @foreach($payload['etudiants'] as $e)
        <section class="lrc-page" @if($loop->first) style="page-break-before:auto" @endif>
            <h2>{{ $e['nom'] }} — {{ $e['matricule'] ?: '—' }}</h2>
            <p class="lrc-meta">{{ $payload['classe'] }} · {{ $payload['annee'] }} · Document de consultation, non officiel</p>
            @if($payload['detail'] ?? false)
                <p class="lrc-meta">Évaluations : notes courantes des évaluations terminées, distinctes de l'instantané du bulletin. Une absence n'est pas présentée comme une note saisie de zéro.</p>
            @endif
            @foreach($e['periodes'] as $p)
                <div class="lrc-period">Semestre {{ $p['semestre'] }} — {{ $p['etat'] }}</div>
                @if($p['ues'] === [])
                    <p>Aucun résultat UE disponible pour ce semestre. Aucune note n'est substituée.</p>
                @else
                    <table class="lrc-table">
                        <thead><tr><th style="width:12%">Code</th><th style="width:33%">UE / ECUE</th><th style="width:9%">Crédits</th><th style="width:12%">Normale /20</th><th style="width:12%">Rattrap. /20</th><th style="width:12%">Effective /20</th><th style="width:10%">Statut</th></tr></thead>
                        <tbody>
                        @foreach($p['ues'] as $ue)
                            <tr class="lrc-ue"><td>{{ $ue['code'] }}</td><td>{{ $ue['nom'] }}</td><td>{{ $ue['credits'] }}</td><td>—</td><td>—</td><td>{{ $fmt($ue['moyenne']) }}</td><td>{{ $ue['statut'] }}</td></tr>
                            @foreach($ue['ecues'] as $el)
                                <tr><td>{{ $el['code'] }}</td><td>{{ $el['nom'] }}</td><td>{{ $el['credits'] }}</td><td>{{ $fmt($el['normale']) }}</td><td>{{ $fmt($el['rattrapage']) }}</td><td>{{ $fmt($el['effective']) }}</td><td>—</td></tr>
                                @if($payload['detail'] ?? false)
                                    @forelse($el['evaluations'] ?? [] as $n)
                                        <tr><td></td><td colspan="3">{{ $n['titre'] }}</td><td>Coef. {{ $fmt($n['coefficient']) }}</td><td>{{ $fmt($n['note']) }}</td><td>{{ $n['etat'] }}</td></tr>
                                    @empty
                                        <tr><td></td><td colspan="6">Aucune note d'évaluation courante disponible</td></tr>
                                    @endforelse
                                @endif
                            @endforeach
                        @endforeach
                        </tbody>
                    </table>
                @endif
                <p class="lrc-meta">Moyenne : <b>{{ $fmt($p['moyenne']) }}/20</b> · Crédits : {{ $p['credits_acquis'] ?? '—' }} / {{ $p['credits_totaux'] ?? '—' }} · Décision : {{ $p['decision'] ?? 'Non renseignée' }}</p>
            @endforeach
        </section>
    @endforeach
</x-pdf-document>
