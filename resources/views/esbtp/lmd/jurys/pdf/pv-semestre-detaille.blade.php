{{-- PV détaillé d'un semestre (A3) et tableau de préparation du jury (A4).
     Un tableau trop large se coupe entre deux UE, jamais au milieu : chaque
     partie reprend le numéro et le nom, à 7 pt au moins. --}}
@php
    $payloads = $payloads ?? [$payload];
    $travail = $payloads[0]['travail'] ?? false;
    $fmt = fn ($n) => $n === null ? '' : number_format((float) $n, 2, ',', ' ');
    $primary = \App\Helpers\SettingsHelper::getPdfSettings()['primary_color'] ?? '#0453cb';
    // Largeurs en mm, marges de 10 mm : 277 utiles en A4 paysage, 400 en A3.
    $identite = $travail
        ? ['N°' => 7, 'IP' => 25, 'Nom et prénoms' => 46]
        : ['N°' => 7, 'IP' => 25, 'Nom et prénoms' => 50, 'Né(e) le' => 18, 'Lieu' => 25, 'Sexe' => 9, 'Nationalité' => 20];
    $resultats = $travail ? ['Moy. sem.' => 13, 'Crédits' => 14, 'Décision' => 27] : ['Moy. sem.' => 13, 'Crédits' => 15, 'Décision' => 33, 'Année session' => 12];
    $place = ($travail ? 277 : 400) - array_sum($identite);
    $largeurNote = 12;
    // DomPDF ajoute les marges et la bordure de la cellule à sa largeur.
    $net = fn ($mm) => $mm - 0.95;
    $decouper = function (array $ues) use ($place, $largeurNote, $resultats): array {
        $parties = [[]];
        $prises = 0;
        foreach ($ues as $i => $ue) {
            $besoin = (count($ue['ecues']) + 2) * $largeurNote;
            if ($prises > 0 && $prises + $besoin > $place) {
                $parties[] = [];
                $prises = 0;
            }
            $parties[array_key_last($parties)][] = $i;
            $prises += $besoin;
        }
        if ($prises > 0 && $prises + array_sum($resultats) > $place) {
            $parties[] = [];
        }

        return $parties;
    };
    $cadre = count($payloads) > 1 ? [] : array_filter([
        'Département' => $payloads[0]['departement'] ?? null,
        'Parcours' => $payloads[0]['parcours'] ?? null,
        'Niveau' => trim(($payloads[0]['niveau'] ?? '').' · '.($payloads[0]['classe'] ?? ''), ' ·') ?: null,
    ]);
@endphp
<x-pdf-document
    :title="$reportTitle ?? ($travail ? 'Tableau de préparation du jury' : 'Procès-verbal de délibération')"
    :subtitle="$reportSubtitle ?? null"
    :filters="$cadre"
    :overrides="['margin_top' => 10, 'margin_right' => 10, 'margin_bottom' => 20, 'margin_left' => 10]"
    orientation="landscape">
    <style>
        table.pv { border-collapse: collapse; table-layout: fixed; margin-top: 1mm; }
        table.pv tr { page-break-inside: avoid; }
        table.pv th, table.pv td { border: .35pt solid #94a3b8; padding: .45mm .4mm; text-align: center; font-size: 7pt; line-height: 1.15; word-wrap: break-word; }
        table.pv th { background: {{ $primary }}; color: #fff; font-weight: bold; }
        table.pv th.code { font-size: 6pt; font-weight: normal; }
        table.pv td.g { text-align: left; }
        table.pv td.moy { font-weight: bold; background: #f1f5f9; }
        table.pv td.ko { color: #b91c1c; }
        table.pied { border-collapse: collapse; margin-top: 4mm; }
        table.pied th, table.pied td { border: .35pt solid #94a3b8; padding: .8mm 2mm; font-size: 7pt; }
        table.pied th { background: #e2e8f0; }
        .pv-sn { font-size: 6pt; color: #64748b; }
        .pv-note { font-size: 7pt; color: #64748b; margin-top: 1mm; }
        .pv-lieu { margin-top: 4mm; text-align: right; font-size: 8pt; font-weight: bold; }
        .pv-titre { font-size: 9pt; font-weight: bold; line-height: 1.2; }
        .pv-travail { font-size: 7pt; font-weight: bold; line-height: 1.2; color: #b45309; }
        .pv-saut { page-break-before: always; }
    </style>

    @foreach($payloads as $p)
        @php $parties = $decouper($p['ues']); @endphp
        @foreach($parties as $n => $indices)
            @php $derniere = $n === array_key_last($parties); @endphp
            <div class="pv-titre {{ $loop->parent->first && $loop->first ? '' : 'pv-saut' }}">
                {{ collect([$p['classe'], $p['departement'], 'Semestre '.$p['semestre']])->filter()->implode(' · ') }}@if(count($parties) > 1) · partie {{ $n + 1 }} sur {{ count($parties) }}@endif
            </div>
            @if($travail)<div class="pv-travail">{{ \App\Exports\LmdPvSemestreDetailleExport::MENTION_TRAVAIL }}</div>@endif
            <table class="pv">
                <thead>
                    <tr>
                        <th colspan="{{ count($identite) }}"></th>
                        @foreach($indices as $i)
                            <th colspan="{{ count($p['ues'][$i]['ecues']) + 2 }}">UE {{ $i + 1 }} : {{ $p['ues'][$i]['code'] }} {{ $p['ues'][$i]['name'] }}</th>
                        @endforeach
                        @if($derniere)<th colspan="{{ count($resultats) }}">Résultats semestriels</th>@endif
                    </tr>
                    <tr>
                        @foreach($identite as $libelle => $largeur)<th style="width: {{ $net($largeur) }}mm;">{{ $libelle }}</th>@endforeach
                        @foreach($indices as $i)
                            @foreach($p['ues'][$i]['ecues'] as $ecue)<th class="code" style="width: {{ $net($largeurNote) }}mm;">{{ $ecue['code'] ?: $ecue['name'] }}</th>@endforeach
                            <th style="width: {{ $net($largeurNote) }}mm;">Moy.</th><th style="width: {{ $net($largeurNote) }}mm;">Année session</th>
                        @endforeach
                        @if($derniere) @foreach($resultats as $libelle => $largeur)<th style="width: {{ $net($largeur) }}mm;">{{ $libelle }}</th>@endforeach @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($p['rows'] as $row)
                        <tr>
                            <td>{{ $row['ordre'] }}</td><td>{{ $row['matricule'] }}</td><td class="g">{{ $row['nom'] }} {{ $row['prenoms'] }}</td>
                            @unless($travail)<td>{{ $row['date_naissance'] }}</td><td class="g">{{ $row['lieu_naissance'] }}</td><td>{{ $row['sexe'] }}</td><td>{{ $row['nationalite'] }}</td>@endunless
                            @foreach($indices as $i)
                                @php $ue = $row['ues'][$i]; @endphp
                                @foreach($ue['notes'] as $e => $note)<td>{{ $fmt($note) }}@if($ue['rattrapages'][$e] ?? null)<div class="pv-sn">SN {{ $fmt($ue['rattrapages'][$e]['normale']) ?: '—' }}</div>@endif</td>@endforeach
                                <td class="moy {{ $ue['moyenne'] !== null && ! $ue['validee'] ? 'ko' : '' }}">{{ $fmt($ue['moyenne']) }}</td>
                                <td>{{ $ue['annee'] }} {{ $ue['session'] }}</td>
                            @endforeach
                            @if($derniere)
                                <td class="moy">{{ $fmt($row['moyenne']) }}</td>
                                <td>@if($row['credits'] !== null){{ $row['credits'] }} / {{ $row['credits_totaux'] }}@endif</td>
                                <td>{{ $row['decision'] }}</td>@unless($travail)<td>{{ $row['annee'] }} {{ $row['session'] }}</td>@endunless
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
        <div class="pv-note">
            @if($travail)
                Notes retenues ; « SN » rappelle la note de session normale d’un élément passé au rattrapage. Case vide : aucune note. Une absence compte zéro dans la moyenne. SN : session normale · SR : rattrapage.
            @else
                Notes des éléments : session normale, comme sur les bulletins. SN : session normale · SR : un élément de l’UE est passé au rattrapage.
            @endif
        </div>

        <table style="width:100%;page-break-inside:avoid;"><tr>
            <td style="vertical-align:top;width:60%;">
                <table class="pied">
                    <tr><th>UE</th><th>Intitulé</th><th>Éléments</th><th>Crédits</th></tr>
                    @foreach($p['ues'] as $ue)
                        <tr>
                            <td>{{ $ue['code'] }}</td><td>{{ $ue['name'] }}</td>
                            <td>{{ collect($ue['ecues'])->map(fn ($e) => trim(($e['code'] ? $e['code'].' : ' : '').$e['name']))->implode(' · ') }}</td>
                            <td style="text-align:center;">{{ $ue['credit'] }}</td>
                        </tr>
                    @endforeach
                </table>
            </td>
            <td style="vertical-align:top;">
                <table class="pied">
                    <tr><th>Statistiques du semestre {{ $p['semestre'] }}</th><th>Nombre</th><th>%</th></tr>
                    @foreach($p['statistiques'] as $stat)
                        <tr><td>{{ $stat['libelle'] }}</td><td style="text-align:center;">{{ $stat['nombre'] }}</td><td style="text-align:center;">{{ number_format($stat['pourcentage'], 1, ',', ' ') }}</td></tr>
                    @endforeach
                </table>
                <div class="pv-note">Présent : une note saisie ou une moyenne de semestre calculée.</div>
                @unless($travail)
                    @php $lieu = trim((string) ($p['ecole']['city'] ?? '')); @endphp
                    <div class="pv-lieu">{{ mb_strtoupper(($lieu !== '' ? $lieu.', ' : '').'le '.($p['date_jury'] ?? '…'), 'UTF-8') }}</div>
                @endunless
            </td>
        </tr></table>
    @endforeach
</x-pdf-document>
