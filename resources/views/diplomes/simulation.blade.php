<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Simulation CEV · {{ $school }} · KLASSCI</title>
    <style>
        :root { --primary:{{ $primary }}; --accent:{{ $accent }}; }
        * { box-sizing:border-box }
        body { margin:0; background:#f3f6fa; background:color-mix(in srgb,var(--primary) 4%,#fafbfc); color:#132743; font:1rem/1.55 system-ui,sans-serif }
        main { width:min(42rem,94%); margin:clamp(1rem,8vh,6rem) auto; overflow:hidden; background:white; border-radius:20px; box-shadow:0 18px 64px #142d5012,0 0 0 1px #142d5010; overflow-wrap:anywhere }
        main:before { content:""; display:block; height:7px; background:linear-gradient(90deg,var(--primary) 84%,var(--accent) 84%) }
        header,section,footer { padding:clamp(1.15rem,5vw,2.2rem) }
        header,footer { display:flex; align-items:center; gap:1rem }
        header { border-bottom:1px solid #e5ebf2 }
        img { width:clamp(64px,15vw,94px); height:84px; object-fit:contain }
        header strong { display:block; font-size:1.22rem; line-height:1.3 }
        small,dt,footer { color:#506078 }
        .warning { display:inline-block; background:#fff2dc; color:#873d09; padding:.4rem .75rem; border-radius:6px; font-size:.75rem; letter-spacing:.045em }
        h1 { font-size:clamp(1.55rem,5vw,2.15rem); line-height:1.15; letter-spacing:-.035em; margin:1.2rem 0 .65rem }
        p { margin:0; color:#43536a }
        dl { margin:1.6rem 0 0 }
        dl div { display:flex; justify-content:space-between; flex-wrap:wrap; gap:.2rem 1rem; border-top:1px solid #e5ebf2; padding:.85rem 0 }
        dd { margin:0; font-weight:650 }
        footer { background:#f7f9fc; padding-block:1.1rem; justify-content:space-between; font-size:.85rem; flex-wrap:wrap }
        footer b { color:#14345c; letter-spacing:.08em; border-left:4px solid var(--primary); padding-left:.6rem }
    </style>
</head>
<body>
<main>
    <header>
        @if($logo)<img src="{{ $logo }}" alt="">@endif
        <div><strong>{{ $school }}</strong>
            @if(filled($subtitle))<small>{{ $subtitle }}</small>@endif
        </div>
    </header>
    <section>
        <strong class="warning">SIMULATION · SANS VALEUR OFFICIELLE</strong>
        <h1>CEV de test reconnu</h1>
        <p>Ce lien correspond à une démonstration. Il ne certifie aucun diplôme.</p>
        <dl>
            <div><dt>Document</dt><dd>{{ $type }}</dd></div>
            <div><dt>Modèle LMD</dt><dd>Version {{ $version }}</dd></div>
            <div><dt>Dossier fictif</dt><dd>{{ $reference }}</dd></div>
        </dl>
    </section>
    <footer><b>KLASSCI</b><span>Vérification documentaire</span></footer>
</main>
</body>
</html>
