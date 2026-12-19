@php
    $visible = array_flip($config['champs']);
    $auth = $type === 'authenticite';
    $lettre = $config['style'] === 'institutionnel';
    $portrait = $config['orientation'] === 'portrait';
    $espace = $config['espacement'] * ($portrait ? ($lettre && !$auth ? .65 : 1) : .35);
    $cevDroite = ($config['position_cev'] ?? 'gauche') === 'droite';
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
body { margin:0; font: {{ $config['taille'] }}pt "{{ $config['police'] }}"; color:{{ $config['encre'] }}; line-height:{{ $portrait ? 1.68 : 1.2 }}; word-wrap:break-word; }
table { width:100%; table-layout:fixed; border-collapse:collapse; }
td { text-align:center; vertical-align:middle; }
header { border-bottom:.6pt solid; padding-bottom:3mm; }
header td { height:{{ $portrait ? ($lettre ? 30 : 24) : 15 }}mm; }
header strong { color:{{ $config['couleur'] }}; font-size:1.45em; line-height:1.18; }

small { font: .79em "DejaVu Serif"; line-height:1.3; }
.ref { color:{{ $config['couleur_reference'] }}; font-weight:bold; margin-top:{{ ($lettre ? 2.5 : 3.4)*$espace }}mm; }
h1 { font-size:1.55em; line-height:1.48; text-align:center; margin:{{ 2.4*$espace }}mm 0 {{ ($lettre ? 3.5 : 2)*$espace }}mm; }
.corps { font-size:{{ $portrait ? '1.08em' : '1em' }}; }
.mention { margin-top:{{ .55*$espace }}mm; }
.resultat { text-align:center; font-weight:bold; margin:{{ $espace }}mm 0; }
.signature { margin-top:{{ ($lettre ? 3 : 2.3)*$espace }}mm; font-size:1em; }
.signer { height:{{ $portrait ? ($lettre ? 22 : 18) : 16 }}mm; }
.signer img { max-width:24mm; max-height:{{ isset($config['hauteur_signature']) ? $config['hauteur_signature'].'px' : '16mm' }}; }
.avis, footer { margin-top:{{ $espace }}mm; font-size:.8em; line-height:1.55; }
footer { text-align:center; }
.filigrane { position:fixed; top:43%; width:100%; transform:rotate(-27deg); font-size:44pt; font-weight:bold; color:#991b1b; opacity:.13; text-align:center; }
</style>
</head>
<body>
@include('esbtp.diplomes.modeles.filigrane')
@if($brouillon)<div class="filigrane">BROUILLON</div>
@elseif(\App\Domain\Diplomes\SimulationCev::fictif($donnees))
    <div class="filigrane" style="font-size:22pt;opacity:.32">TEST · SANS VALEUR OFFICIELLE</div>
@endif
<header><table><tr>
@include('esbtp.diplomes.modeles.logo', ['position'=>'left','classique'=>false])
    <td style="width:{{ isset($images['logo']) && ($config['position_logo'] ?? 'left') !== 'center' ? 80 : 100 }}%">@include('esbtp.diplomes.modeles.logo', ['position'=>'center','classique'=>false])<strong>{!! nl2br(e(mb_strtoupper($ecole))) !!}</strong>
        @if(filled($config['entete'] ?? null))<br><small>{!! nl2br(e($config['entete'])) !!}</small>@endif
    </td>
    @include('esbtp.diplomes.modeles.logo', ['position'=>'right','classique'=>false])

</tr></table></header>
<div class="ref">N° {{ $numero }}</div>
<h1>{!! nl2br(e($lettre ? preg_replace('/^ATTESTATION +/', "ATTESTATION\n", $titre) : $titre)) !!}</h1>
<div class="corps">
    @include('esbtp.diplomes.modeles.corps-attestation')
</div>
<table class="signature"><tr>
    @unless($cevDroite)
        <td style="width:35mm">@include('esbtp.diplomes.modeles.cev')</td>
    @endunless
    @if(filled($config['cosignataire'] ?? null))
        <td>{{ $config['fonction_secondaire'] }}<div class="signer"></div><strong>{{ $config['cosignataire'] }}</strong></td>
    @elseif(!$cevDroite)
        <td style="width:18%"></td>
    @endif
    <td>
        <div style="margin-bottom:{{ ($lettre ? 1.15 : 1.6)*$espace }}mm">Fait @if(filled($config['ville'] ?? null))à {{ $config['ville'] }}, @endif le {{ $dateFr($donnees['date_emission'] ?? now()) }}</div>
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
    @if($cevDroite)
        <td style="width:35mm">@include('esbtp.diplomes.modeles.cev')</td>
    @endif
</tr></table>
@if(filled($config['mentions'] ?? null))
    <div class="avis"><u>{{ $config['titre_avis'] ?? 'AVIS IMPORTANT' }}</u><br>{!! nl2br(e($config['mentions'])) !!}</div>
@endif
@if(filled($config['pied'] ?? null))<footer>{!! nl2br(e($config['pied'])) !!}</footer>@endif
</body></html>
