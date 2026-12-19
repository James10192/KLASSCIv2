<section class="rp-detail">
    <h2>Évaluations par classe · {{ $report['periode_label'] }}</h2>
    @if(count($report['detail']))
        <div class="table-responsive">
            <table class="table-modern rp-table">
                <thead><tr><th scope="col">Classe</th><th scope="col">Évaluations passées</th><th scope="col">Sans saisie</th></tr></thead>
                <tbody>
                @foreach($report['detail'] as $ligne)
                    <tr><td>{{ $ligne['classe'] }}</td><td>{{ $ligne['evaluations'] }}</td><td>{{ $ligne['vides'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p role="status">Aucune évaluation passée pour ce semestre de {{ $report['annee'] }}.</p>
    @endif
    <p>Le semestre est celui indiqué sur chaque évaluation. Seules les évaluations antérieures au {{ now()->format('d/m/Y') }} sont comptées, hors brouillons et annulations. Une évaluation sans saisie ne contient aucune note non archivée.</p>
</section>
