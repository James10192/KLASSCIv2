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
        main { width:min(42rem,100%); margin:clamp(1rem,6vh,4rem) auto; padding:0 1rem; overflow-wrap:anywhere }
        article { background:var(--paper); border-radius:14px; box-shadow:0 12px 40px #0b245414;
            padding:0 clamp(1rem,5vw,2.25rem) 1rem }
        article:before { content:""; display:block; height:5px; background:linear-gradient(90deg,var(--school) 80%,var(--accent) 80%) }
        header { display:flex; align-items:center; gap:1rem; padding:1.25rem 0; border-bottom:1px solid var(--line) }
        header img { width:clamp(4rem,20vw,6.5rem); height:5rem; object-fit:contain; background:white; border-radius:8px }
        header strong { display:block; font-size:1.2rem; line-height:1.25 }
        small,dt,p,footer { color:var(--label) }
        h1 { display:flex; align-items:center; gap:.75rem; margin:1.6rem 0 .7rem; font-size:clamp(1.45rem,4.5vw,2rem); line-height:1.16; letter-spacing:-.025em }
        svg { flex:none; width:1.3em; height:1.3em; color:var(--error) }
        .valide svg { color:var(--ok) }
        .test svg,.warning { color:var(--warn) }
        .warning { font-size:.875rem }
        p { margin:.6rem 0 1rem }
        dl { margin:1.5rem 0 0 }
        dl div { display:grid; grid-template-columns:35% 1fr; gap:.25rem 1rem; border-top:1px solid var(--line); padding:.85rem 0 }
        dd { margin:0; text-align:right; font-weight:600 }
        footer { margin:1.25rem .5rem; font-size:.875rem }
        footer b { display:block; color:var(--ink); margin-bottom:.35rem }
        @media(max-width:32rem){dl div{grid-template-columns:1fr} dd{text-align:left} dt{font-size:.875rem} main{padding:0 .75rem}}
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
        <h1 class="{{ $etat }}">
            <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="16" cy="16" r="14"/>
                <path d="{{ $etat === 'valide' ? 'M9 16l5 5 9-10' : 'M16 9v9M16 23v.2' }}"/>
            </svg>
            {{ $titre }}
        </h1>
        @yield('controle')
    </article>
    <footer><b>KLASSCI · Vérification documentaire</b>@yield('portee')</footer>
</main>
</body>
</html>
