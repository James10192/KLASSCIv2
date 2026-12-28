<x-pdf-document :title="$reportTitle" :subtitle="$reportSubtitle" orientation="landscape">
    @if($annexe)
        <p>Décisions validées · valeurs sur 20 · {{ count($rows) }} ajustement(s)</p>
        <table class="report-table">
            <thead><tr><th>Dossier</th><th>Matière et semestre</th><th>Cible</th><th>Avant</th><th>Points</th><th>Après</th><th>Motif et vote</th><th>Traçabilité</th></tr></thead>
            <tbody>
            @foreach($rows as $r)
                <tr>
                    <td>{{ $r['identite'] }}<br>{{ $r['code'] }}</td>
                    <td>S{{ $r['semestre'] }} · {{ $r['matiere'] }}</td>
                    <td>{{ $r['cible'] }}</td><td>{{ $r['avant'] }}</td><td>+{{ $r['points'] }}</td><td>{{ $r['apres'] }}</td>
                    <td style="width:25%;word-wrap:break-word">{{ $r['motif'] }}<br>{{ $r['vote'] }}</td>
                    <td>Décision {{ $r['id'] }}<br>Saisie {{ $r['auteur'] }} · {{ $r['date'] }}<br>Validation {{ $r['validateur'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @else
        <p>Cocher les dossiers retenus, indiquer la composante et les points accordés. Un tiret indique une valeur indisponible.</p>
        <table class="report-table">
            <thead><tr><th>Choix</th><th>Dossier</th><th>UE et matière</th><th>TD</th><th>CM</th><th>TP</th><th>Moyenne</th><th>Éligible</th><th>Cible</th><th>Points</th><th style="width:18%">Observations</th></tr></thead>
            <tbody>
            @foreach($rows as $r)
                <tr>
                    <td style="height:25px">[ &nbsp; ]</td><td>{{ $r[0] }}@if($nominatif)<br>{{ $r[1] }}@endif</td>
                    <td>S{{ $r[2] }} · {{ $r[3] }}<br><b>{{ $r[4] }}</b></td>
                    @foreach(array_slice($r, 5, 4) as $note)
                        <td>{{ $note === null ? '—' : number_format($note, 2, ',', '') }}</td>
                    @endforeach
                    <td>{{ $r[9] }}</td><td></td><td></td><td></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</x-pdf-document>
