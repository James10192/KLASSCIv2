@php
    $pdfSettings = \App\Helpers\SettingsHelper::getPdfSettings();
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>PV annuel</title>
    @include('pdf.partials.theme')
    <style>
        @page { margin: 10mm 8mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #1e293b; margin: 0; }
        table.data { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 3mm; }
        table.data th, table.data td {
            border: 0.4pt solid #94a3b8; padding: 1mm .7mm; text-align: center;
            overflow-wrap: break-word; word-wrap: break-word; font-size: 7.5pt;
        }
        table.data th { background: {{ $pdfSettings['header_bg_color'] ?? $pdfSettings['primary_color'] ?? '#0453cb' }}; color: {{ $pdfSettings['header_text_on_bg'] ?? '#ffffff' }}; }
        table.data th.section { text-align: left; font-size: 8.5pt; padding: 1.5mm; }
        table.data td.nom { text-align: left; }
        table.data td.moy { background: #edf2f7; font-weight: bold; }
        .semestre { page-break-before: always; }
        .contexte { margin: 2mm 0; }
    </style>
</head>
<body>
@php
    $school = $school ?? $payload['ecole'] ?? \App\Helpers\SettingsHelper::getSchoolInfo();
    $contexte = implode(' · ', array_filter([
        $payload['annee'] ?? null, $payload['departement'] ?? null, $payload['parcours'] ?? null,
        $payload['niveau'] ?? null, $payload['classe'] ?? null,
    ]));
    $note = static fn ($valeur) => is_numeric($valeur) ? number_format((float) $valeur, 2, ',', '') : ($valeur ?? '—');
@endphp
@include('pdf.partials.banner', [
    'title' => 'Procès-verbal annuel',
    'subtitle' => $contexte,
    'compact' => true,
    'school' => $school,
])
<p class="contexte">Document de travail du jury · Non officiel · Le tiret indique une donnée indisponible.</p>
<p class="contexte">CC = contrôle continu · CM = examen · Moy. ECUE = moyenne du bulletin en session normale (SN) · SR = rattrapage.</p>
<table class="data">
    <thead>
        <tr>
            <th style="width: 3%">N°</th><th>IP</th><th>Nom</th><th>Prénoms</th>
            <th>Né(e) le</th><th>Lieu</th><th style="width: 4%">Sexe</th><th>Nationalité</th>
            <th>Moy S{{ $payload['semestres']['premier'] ?? 1 }}</th>
            <th>Moy S{{ $payload['semestres']['second'] ?? 2 }}</th>
            <th>Moy. ann.</th><th>Crédits</th><th>Décision</th><th>Mention</th>
        </tr>
    </thead>
    <tbody>
    @forelse ($payload['rows'] as $row)
        <tr>
            <td>{{ $row['ordre'] }}</td>
            <td>{{ $row['matricule'] }}</td>
            <td class="nom">{{ $row['nom'] }}</td>
            <td class="nom">{{ $row['prenoms'] }}</td>
            <td>{{ $row['date_naissance'] }}</td>
            <td>{{ $row['lieu_naissance'] }}</td>
            <td>{{ $row['sexe'] }}</td>
            <td>{{ $row['nationalite'] ?? '—' }}</td>
            <td>{{ $note($row['moy_s1']) }}</td>
            <td>{{ $note($row['moy_s2']) }}</td>
            <td class="moy">{{ $note($row['moy_annuelle']) }}</td>
            <td>{{ $row['credits_annuels'] ?? '—' }}</td>
            <td>{{ $row['decision'] ?? '—' }}</td>
            <td>{{ $row['mention_annuelle'] ?? '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="14">Aucune donnée de bulletin pour ce jury.</td></tr>
    @endforelse
    </tbody>
</table>

@if (!empty($payload['rows']))
@foreach ($payload['details'] ?? [] as $semestre => $unites)
    <div class="semestre">
        <strong>{{ $school['name'] ?? '' }} · PV annuel de travail · Semestre {{ $semestre }}</strong>
        <p class="contexte">{{ $contexte }}</p>
    </div>
    <table class="data">
        <thead>
            <tr>
                <th>N°</th><th>IP</th><th>Nom et prénoms</th><th>Moy S{{ $semestre }}</th><th>Crédits</th>
                <th>Décision</th><th>Mention</th><th>Année d’obtention</th><th>Session</th>
            </tr>
        </thead>
        <tbody>
        @foreach ($payload['rows'] as $row)
            @php($resultat = $row['details'][$semestre] ?? [])
            <tr>
                <td>{{ $row['ordre'] }}</td><td>{{ $row['matricule'] }}</td>
                <td class="nom">{{ $row['nom'] }} {{ $row['prenoms'] }}</td>
                <td class="moy">{{ $note($resultat['moyenne'] ?? null) }}</td>
                @foreach (['credits', 'decision', 'mention', 'annee', 'session'] as $cle)
                    <td>{{ $resultat[$cle] ?? '—' }}</td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table>

    {{-- Limiter la largeur sur A4 et conserver l’identité et le bilan de l’UE dans chaque bloc. --}}
    @foreach ($unites as $ueId => $ue)
        @php($blocs = array_chunk($ue['ecues'], 2, true) ?: [[]])
        @foreach ($blocs as $bloc)
            <table class="data" @if (count($payload['rows']) > 12) style="page-break-before: always" @endif>
                <thead>
                    <tr>
                        <th class="section" colspan="{{ 7 + 3 * count($bloc) }}">
                            S{{ $semestre }} · {{ $ue['code'] }} {{ $ue['name'] }} · {{ $ue['credit'] ?? '—' }} CECT
                            @if (count($blocs) > 1) · Partie {{ $loop->iteration }} / {{ count($blocs) }} @endif
                        </th>
                    </tr>
                    <tr>
                        <th rowspan="2">N°</th><th rowspan="2">IP</th><th rowspan="2">Nom et prénoms</th>
                        @foreach ($bloc as $intitule)
                            <th colspan="3">{{ $intitule }}</th>
                        @endforeach
                        <th colspan="4">Résultat de l’UE</th>
                    </tr>
                    <tr>
                        @foreach ($bloc as $intitule)
                            <th>CC</th><th>CM</th><th>Moy.</th>
                        @endforeach
                        <th>Moy. UE</th><th>Mention</th><th>Année</th><th>Session</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($payload['rows'] as $row)
                    @php($resultatUe = $row['details'][$semestre]['ues'][$ueId] ?? [])
                    <tr>
                        <td>{{ $row['ordre'] }}</td><td>{{ $row['matricule'] }}</td>
                        <td class="nom">{{ $row['nom'] }} {{ $row['prenoms'] }}</td>
                        @foreach ($bloc as $matiereId => $intitule)
                            @foreach (['cc', 'cm', 'moyenne'] as $cle)
                                <td>{{ $note($resultatUe['ecues'][$matiereId][$cle] ?? null) }}</td>
                            @endforeach
                        @endforeach
                        <td class="moy">{{ $note($resultatUe['moyenne'] ?? null) }}</td>
                        <td>{{ $resultatUe['mention'] ?? '—' }}</td>
                        <td>{{ $resultatUe['annee'] ?? '—' }}</td>
                        <td>{{ $resultatUe['session'] ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endforeach
    @endforeach
@endforeach
@endif
</body>
</html>
