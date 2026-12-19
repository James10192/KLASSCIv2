@php
    $visible = array_flip($config['champs']);
    $auth = $type === 'authenticite';
    $lettre = $config['style'] === 'institutionnel';
    $portrait = $config['orientation'] === 'portrait';
    $espace = $config['espacement'] * ($portrait ? 1 : .35);
    $ecole = ($config['etablissement'] ?? null) ?: 'Établissement à préciser';
    $titre = mb_strtoupper($config['titre']);
    $dateFr = static function ($date) use ($lettre) {
        if (blank($date)) return '';
        $jour = $date instanceof DateTimeInterface ? \Carbon\Carbon::instance($date)
            : \Carbon\Carbon::parse(str_replace('/', '-', $date));
        return $lettre ? $jour->locale('fr')->translatedFormat('d F Y') : $jour->format('d/m/Y');
    };
@endphp
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{{ $config['titre'] }} — {{ $numero }}</title>
<style>
@page { margin: {{ $config['marge'] }}mm; }
body { margin:0; font: {{ $config['taille'] }}pt "{{ $config['police'] }}"; color:{{ $config['encre'] }}; line-height:{{ $portrait ? 1.65 : 1.2 }}; word-wrap:break-word; }
table { width:100%; table-layout:fixed; border-collapse:collapse; }
td { text-align:center; vertical-align:middle; }
header { border-bottom:.6pt solid; padding-bottom:3mm; }
header strong { color:{{ $config['couleur'] }}; font-size:1.3em; line-height:1.18; }
header img { max-width:26mm; max-height:24mm; }
small { font-size:.78em; }
.ref { color:{{ $config['couleur_reference'] }}; font-weight:bold; margin-top:{{ 2.5*$espace }}mm; }
h1 { font-size:1.48em; text-align:center; margin:{{ 2*$espace }}mm 0 {{ ($lettre ? 3 : 2)*$espace }}mm; }
.resultat { text-align:center; font-weight:bold; margin:{{ $espace }}mm 0; }
.signature { margin-top:{{ 3*$espace }}mm; }
.signer { height:18mm; }
.signer img { max-width:24mm; max-height:16mm; }
.avis, footer { margin-top:{{ $espace }}mm; font-size:.8em; line-height:1.4; }
footer { text-align:center; }
.filigrane { position:fixed; top:43%; width:100%; transform:rotate(-27deg); font-size:44pt; font-weight:bold; color:#991b1b; opacity:.13; text-align:center; }
</style>
</head>
<body>
@if($brouillon)<div class="filigrane">BROUILLON</div>@endif
<header><table><tr>
    @isset($images['logo'])<td style="width:29mm"><img src="{{ $images['logo'] }}" alt=""></td>@endisset
    <td><strong>{!! nl2br(e(mb_strtoupper($ecole))) !!}</strong>
        @if(filled($config['entete'] ?? null))<br><small>{!! nl2br(e($config['entete'])) !!}</small>@endif
    </td>
</tr></table></header>
<div class="ref">N° {{ $numero }}</div>
<h1>{!! nl2br(e($lettre ? preg_replace('/^ATTESTATION +/', "ATTESTATION\n", $titre) : $titre)) !!}</h1>
@include('esbtp.diplomes.modeles.corps-attestation')
<table class="signature"><tr>
    @if(($config['position_cev'] ?? 'gauche') === 'gauche')
            <td style="width:35mm">@include('esbtp.diplomes.modeles.cev')</td>
        @endif
    @if(filled($config['cosignataire'] ?? null))
        <td>{{ $config['fonction_secondaire'] }}<div class="signer"></div><strong>{{ $config['cosignataire'] }}</strong></td>
    @else
        <td style="width:18%"></td>
    @endif
    <td>
        <div style="margin-bottom:{{ $espace }}mm">Fait @if(filled($config['ville'] ?? null))à {{ $config['ville'] }}, @endif le {{ $dateFr($donnees['date_emission'] ?? now()) }}</div>
        <span style="{{ $lettre ? 'font-weight:bold' : 'text-decoration:underline' }}">{{ $config['fonction'] ?? 'Fonction à préciser' }}</span>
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
        <td style="width:35mm">@include('esbtp.diplomes.modeles.cev')</td>
    @endif
    </tr></table>
@if(filled($config['mentions'] ?? null))
    <div class="avis"><u>{{ $config['titre_avis'] ?? 'AVIS IMPORTANT' }}</u><br>{!! nl2br(e($config['mentions'])) !!}</div>
@endif
@if(filled($config['pied'] ?? null))<footer>{!! nl2br(e($config['pied'])) !!}</footer>@endif
</body></html>
