<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $config['titre'] }} — {{ $numero }}</title>
    @include('pdf.partials.theme')
    <style>
        @page { margin: {{ $config['marge'] }}mm; }
        body { font-family: "{{ $config['police'] }}", "DejaVu Sans"; color: {{ $config['encre'] }}; font-size: {{ $config['taille'] }}pt; line-height: 1.32; overflow-wrap: break-word; }
        body, h1, h2, p { margin: 0; }
        .cadre { position: fixed; inset: 0; left: -4mm; top: -4mm; bottom: -4mm; right: -4mm; border: 1mm {{ $config['bordure'] }} {{ $config['couleur_cadre'] ?? $config['couleur'] }}; }
        .filigrane { position: fixed; top: 42%; left: 0; width: 100%; transform: rotate(-27deg); font-size: 44pt; font-weight: bold; color: #b91c1c; opacity: .15; text-align: center; z-index: 100; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td, th, div, p { word-wrap: break-word; }
        .entete { border-bottom: 1.5pt solid {{ $config['couleur'] }}; }
        .entete td { padding-bottom: 3mm; }
        .ecole, h1, h2 { color: {{ $config['couleur'] }}; font-weight: bold; }
        .ecole { font-size: 1.26em; }
        h1 { font-size: 1.62em; text-align: center; margin-top: {{ $config['espacement'] }}mm; }
        h2 { font-size: 1.28em; text-align: center; }
        .centre { text-align: center; }
        .bloc { margin-top: {{ $config['espacement'] }}mm; }
        .petit { font-size: .83em; }
        .reperes { text-align: right; width: 29%; }
        .signatures { page-break-inside: avoid; }
        .signatures td { text-align: center; vertical-align: top; }
        .signer { height: 17mm; }
        .signer img { max-height: {{ isset($config['hauteur_signature']) ? $config['hauteur_signature'].'px' : '16mm' }}; max-width: 24mm; }
        .pied { padding-top: 2mm; border-top: .5pt solid {{ $config['couleur'] }}; text-align: center; }
        .jury td, .jury th { border: .5pt solid #94a3b8; padding: 1.5mm; text-align: left; }
        .jury thead th { background: #f1f5f9 !important; color: {{ $config['couleur'] }} !important; }
        .jury tr { page-break-inside: avoid; }
        .jury thead { display: table-header-group; }
        .brouillon { color: #991b1b; font-weight: bold; }
        @if($type !== 'pv' && $config['orientation'] === 'portrait')
            body { line-height: 1.55; }
            .entete td { padding-top: 3mm; padding-bottom: 5mm; }
            h1 { margin-top: {{ $config['espacement'] * 3 }}mm; font-size: 1.85em; }
            .bloc { margin-top: {{ $config['espacement'] * 2 }}mm; }
            .signatures { margin-top: {{ $config['espacement'] * 3 }}mm; }
            .pied { margin-top: {{ $config['espacement'] * 2.5 }}mm; }
        @endif
    </style>
</head>
<body>
@php
    $visible = array_flip($config['champs']);
    $dateFr = static function ($date) {
        if ($date instanceof \DateTimeInterface) return $date->format('d/m/Y');
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $date, $m) ? "$m[3]/$m[2]/$m[1]" : $date;
    };
@endphp
@if($type === 'pv' || !isset($config['retrait_cadre']))<div class="cadre"></div>@endif
@include('esbtp.diplomes.modeles.filigrane')
@if($brouillon)<div class="filigrane">BROUILLON</div>
@elseif(\App\Domain\Diplomes\SimulationCev::fictif($donnees))
    <div class="filigrane" style="font-size:22pt;opacity:.32">TEST · SANS VALEUR OFFICIELLE</div>
@endif
<table class="entete">
    <tr>
    @include('esbtp.diplomes.modeles.logo', ['position'=>'left','classique'=>true])
        <td style="width:{{ isset($images['logo']) && ($config['position_logo'] ?? 'left') !== 'center' ? 55 : 71 }}%">@include('esbtp.diplomes.modeles.logo', ['position'=>'center','classique'=>true])<div class="ecole">{{ $config['etablissement'] ?? 'Établissement à préciser' }}@if(filled($config['sigle'] ?? null)) ({{ $config['sigle'] }})@endif</div>
            <div class="petit">{!! nl2br(e($config['entete'] ?? '')) !!}</div></td>
    @include('esbtp.diplomes.modeles.logo', ['position'=>'right','classique'=>true])

        <td class="reperes petit"><strong style="color:{{ $config['couleur_reference'] ?? $config['encre'] }}">{{ $numero }}</strong>
            @if($brouillon)<div class="brouillon">Sans valeur officielle</div>@endif
            @if($type !== 'pv')<div>@if(filled($config['ville'] ?? null)){{ $config['ville'] }}, @endif{{ $dateFr($donnees['date_emission'] ?? now()) }}</div>@endif
        </td>
    </tr>
</table>
<h1>{{ $config['titre'] ?? \App\Domain\Diplomes\ModeleDiplome::TYPES[$type] }}</h1>
@foreach($config['blocs'] as $bloc)
    @switch($bloc)
        @case('texte')
            <p class="bloc">{!! nl2br(e($config['texte'] ?? '')) !!}</p>
            @break
        @case('identite')
            <div class="bloc centre">
                <h2>@isset($visible['civilite']){{ $donnees['civilite'] ?? '' }}@endisset {{ $donnees['nom'] }} {{ $donnees['prenoms'] }}</h2>
                @include('esbtp.diplomes.modeles.naissance')
                @isset($visible['matricule'])<div class="petit">Matricule {{ $donnees['matricule'] ?? '—' }}</div>@endisset
            </div>
            @break
        @case('resultat')
            <div class="bloc centre">
                <strong>{{ $donnees['diplome'] }}</strong>
                @if(filled($donnees['specialite'] ?? null))<br>{{ $config['libelle_specialite'] ?? '' }} {{ $donnees['specialite'] }}@endif
            </div>
            @break
        @case('details')
            <div class="bloc">
                <p>Décision du {{ $config['instance_jury'] ?? 'jury' }} du {{ $dateFr($donnees['date_jury'] ?? '—') }}
                    @if(filled($config['lieu_jury'] ?? null)) à {{ $config['lieu_jury'] }}@endif
                    @if(isset($visible['reference_pv']) && filled($donnees['reference_pv'] ?? null)) · PV {{ $donnees['reference_pv'] }}@endif</p>
                @if(isset($visible['mention']) && filled($donnees['mention'] ?? null))<p>{{ $config['libelle_mention'] ?? 'Mention' }} {{ $donnees['mention'] }}</p>@endif
                @isset($visible['annee'])<p>Année universitaire {{ $donnees['annee'] ?? '—' }}</p>@endisset
            </div>
            @break
        @case('jury')
            <div class="bloc">
                <strong>{{ $donnees['type_jury'] ?? 'Jury' }} · {{ $dateFr($donnees['date_jury'] ?? '—') }}</strong>
                · {{ $donnees['annee'] ?? '' }}<br>
                {{ $donnees['diplome'] ?? '' }} {{ $donnees['specialite'] ?? '' }}
                @if(isset($visible['promotion']) && filled($donnees['promotion'] ?? null)) · {{ $donnees['promotion'] }}@endif
                @if(isset($visible['classe']) && filled($donnees['classe'] ?? null)) · {{ $donnees['classe'] }}@endif
            </div>
            @break
        @case('liste')
            <table class="bloc jury petit">
                <thead><tr>
                    <th>Matricule</th><th style="width:32%">Nom et prénoms</th>
                    @isset($visible['moyenne'])<th>Moyennes</th>@endisset
                    <th>Décision</th>@isset($visible['mention'])<th>Mention</th>@endisset
                </tr></thead>
                <tbody>
                @foreach($lignes as $ligne)
                    <tr>
                        <td>{{ $ligne['matricule'] }}</td><td>{{ $ligne['nom'] }} {{ $ligne['prenoms'] }}</td>
                        @isset($visible['moyenne'])<td>{{ $ligne['moyenne'] ?? '—' }}</td>@endisset
                        <td>{{ $ligne['decision'] }}</td>@isset($visible['mention'])<td>{{ $ligne['mention'] ?? '—' }}</td>@endisset
                    </tr>
                @endforeach
                </tbody>
            </table>
            @break
    @endswitch
@endforeach
@if(filled($config['mentions'] ?? null))
    <p class="bloc petit">@if(filled($config['titre_avis'] ?? null))<strong>{{ $config['titre_avis'] }}</strong><br>@endif{!! nl2br(e($config['mentions'])) !!}</p>
@endif
<table class="bloc signatures petit">
    <tr>
        @if($type !== 'pv')
            @if(($config['position_cev'] ?? 'gauche') === 'gauche')
            <td style="width:35mm">
                @include('esbtp.diplomes.modeles.cev')
            </td>
        @endif
        @endif
        @if(filled($config['cosignataire'] ?? null))
            <td>{{ $config['fonction_secondaire'] }}<div class="signer"></div><strong>{{ $config['cosignataire'] }}</strong></td>
        @endif
        <td>{{ $config['fonction'] ?? 'Fonction à préciser' }}
            <div class="signer">
                @unless($brouillon)
                    @foreach(['signature','cachet'] as $cle)
                        @isset($images[$cle])<img src="{{ $images[$cle] }}" alt="">@endisset
                    @endforeach
                @endunless
            </div>
            <strong>{{ $config['signataire'] ?? 'Signataire à préciser' }}</strong>
        </td>
    @if($type !== 'pv' && ($config['position_cev'] ?? 'gauche') === 'droite')
        <td style="width:35mm">
                @include('esbtp.diplomes.modeles.cev')
            </td>
    @endif
    </tr>
</table>
@if(filled($config['pied'] ?? null))
    <div class="bloc pied petit">{!! nl2br(e($config['pied'])) !!}</div>
@endif
</body>
</html>
