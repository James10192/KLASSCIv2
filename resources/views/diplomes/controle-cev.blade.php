<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ $titre }} · KLASSCI</title>
    <style>
        :root {
            color-scheme:light dark;
            --school:{{ $primary ?? '#0453cb' }};
            --accent:{{ $accent ?? '#5e91de' }};
            --paper:white; --ink:#0f172a; --label:#475569; --line:#dbe3ef;
            --surface:#f1f5fa; --ok:#116338; --warn:#884005; --error:#a1252f;
        }
        * { box-sizing:border-box }
        body { margin:0; font:1rem/1.5 -apple-system,BlinkMacSystemFont,system-ui,sans-serif;
            color:var(--ink); background:var(--surface); font-variant-numeric:tabular-nums }
        main { container:cev / inline-size; width:min(54rem,100%); margin:clamp(1rem,6vh,4rem) auto; padding:0 1rem; overflow-wrap:anywhere }
        article { --space:clamp(1.125rem,5vw,2.5rem); background:var(--paper); border-radius:16px;
            box-shadow:0 12px 36px #0b245411; padding:0 var(--space) 1.5rem; overflow:hidden }
        article:before { content:""; display:block; margin-inline:calc(-1 * var(--space)); height:8px;
            background:linear-gradient(90deg,var(--school) 78%,var(--accent) 78%) }
        header { display:flex; align-items:center; gap:1.25rem; padding:1.5rem 0 }
        article header strong {font-size:clamp(1.125rem,3.2vw,1.65rem)}
        .outcome {padding:1.5rem var(--space);margin-inline:calc(-1 * var(--space));background:color-mix(in srgb,var(--school) 6%,var(--paper));border-block:1px solid var(--line)}
        .outcome h1 {margin:0}
        .outcome .warning {margin-top:.85rem}
        .outcome svg {border-radius:12px;background:var(--paper)}
        .outcome+.details {padding-top:.75rem}
        .details dl {margin-top:.75rem}
        .details dl div:first-child {border-top:0}
        .details dd {color:var(--ink);font-size:1.0625rem;line-height:1.4}
        .details p {max-width:66ch}
        @media(min-width:44rem) {
            .details dl div {grid-template-columns:12rem 1fr;padding-block:1.125rem}
            header img {min-height:6rem}
        }
        header img { width:clamp(4.75rem,21vw,7rem); height:5.25rem; object-fit:contain; background:white; border-radius:8px; flex:none }
        header strong { display:block; font-size:clamp(1.05rem,3.8vw,1.35rem); line-height:1.22; text-wrap:balance }
        small,dt,p,footer { color:var(--label) }
        small { display:block; margin-top:.25rem }
        h1 { display:flex; align-items:center; gap:.8rem; margin:1.6rem 0 1rem; font-size:clamp(1.42rem,4.6vw,2rem);
            line-height:1.14; letter-spacing:-.025em; text-wrap:balance }
        svg { flex:none; width:1.82em; height:1.82em; padding:.33em; border-radius:50%;
            color:var(--error); background:color-mix(in srgb,currentColor 10%,transparent) }
        .valide svg { color:var(--ok) }
        .test svg,.warning { color:var(--warn) }
        .warning { display:block; font-size:.875rem; padding:.62rem .85rem; border-left:3px solid;
            background:color-mix(in srgb,currentColor 8%,transparent) }
        p { margin:1rem 0 0; text-wrap:pretty }
        dl { margin:1.4rem 0 0; border-bottom:1px solid var(--line) }
        dl div { display:grid; grid-template-columns:29% minmax(0,1fr); align-items:baseline; gap:.15rem 1rem;
            border-top:1px solid var(--line); padding:.85rem 0 }
        dt { font-size:.92rem }
        dd { margin:0; font-weight:600 }
        footer { margin:1.25rem .5rem; font-size:.875rem }
        footer b { display:block; color:var(--ink); margin-bottom:.35rem }
        @media(max-width:32rem){
            dl div{grid-template-columns:1fr; padding:.68rem 0}
            main{padding:0 .75rem; margin:1rem auto}
            header{padding:1rem 0; gap:.75rem}
            h1{margin-top:1.2rem}
        }
        /* La largeur disponible en rem tient compte du grossissement du texte. */
        @container cev (max-width:18rem) {
            article { --space:4cqi }
            header, .outcome h1 { flex-direction:column; align-items:flex-start; gap:.5rem }
            header img { width:min(30cqi,5rem); height:auto; max-height:5rem }
            header div { width:100% }
            .outcome { padding-block:1rem }
            .warning { padding:.5rem .35rem }
            .details dl div { grid-template-columns:minmax(0,1fr) }
        }
        @media(prefers-color-scheme:dark){:root{--paper:#172233;--surface:#0e1624;--ink:#f8fafc;--label:#d2dbea;--line:#42526a;--ok:#74e6ae;--warn:#ffd083;--error:#ffa9b0}}
        @media(forced-colors:active){article{border:1px solid CanvasText}}
    </style>
</head>
<body>
<main>
    <article>
        <header>
            @if(!empty($logo))<img src="{{ $logo }}" alt="">@endif
            <div><strong>{{ $emetteur }}</strong>
                @if(!empty($subtitle))<small>{{ $subtitle }}</small>@endif
            </div>
        </header>
        <div class="outcome">
        <h1 class="{{ $etat }}">
            <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="16" cy="16" r="14"/>
                <path d="{{ $etat === 'valide' ? 'M9 16l5 5 9-10' : 'M16 9v9M16 23v.2' }}"/>
            </svg>
            {{ $titre }}
        </h1>
        @yield('avertissement')
        </div>
        <div class="details">@yield('controle')</div>
    </article>
    <footer><b>KLASSCI · Vérification documentaire</b>@yield('portee')</footer>
</main>
</body>
</html>
