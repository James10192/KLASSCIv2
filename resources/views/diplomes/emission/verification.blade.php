<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Vérification d’une attestation</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f1f5f9;color:#1e293b;font:1rem/1.55 system-ui,sans-serif}
        main{max-width:36rem;margin:8vh auto;padding:1rem;overflow-wrap:anywhere}
        article{background:white;border:1px solid #dbe4ef;border-top:5px solid #0453cb;border-radius:1rem;padding:clamp(1rem,5vw,2rem)}
        h1{font-size:1.65rem;margin:.5rem 0 1rem}header{font-size:.9rem;font-weight:700;color:#0453cb}
        dt,footer{color:#475569;font-size:.9rem}dd{margin:0 0 1rem;font-weight:600}
        footer{border-top:1px solid #e2e8f0;padding-top:1rem}.valide{color:#047857}.annule,.remplace{color:#9f1239}
        @media print{body{background:white}main{margin:0 auto}}
        article{border:0;padding-top:0;overflow:hidden;box-shadow:0 12px 48px #0c315410}
        article:before{content:'';display:block;margin:0 -2rem 1rem;height:6px;background:linear-gradient(90deg,{{ $primary ?? '#0453cb' }} 84%,{{ $accent ?? '#f59e0b' }} 84%)}
        header{display:flex;align-items:center;gap:1rem;color:#19334e;font-size:1.1rem;margin-bottom:1rem}
        header img{width:74px;height:74px;object-fit:contain}
    </style>
</head>
<body>
<main>
    <article>
        <header>@if(!empty($logo))<img src="{{ $logo }}" alt="">@endif
            {{ $resultat['etablissement'] ?? 'Vérification d’une attestation' }}
        </header>
        @if($resultat)
            @if($resultat['fictif'])<strong>TEST · SANS VALEUR OFFICIELLE</strong>@endif
            <h1 class="{{ $resultat['statut'] }}">{{ ['valide' => $resultat['fictif'] ? 'Attestation de test reconnue' : 'Attestation valide', 'annule' => 'Attestation annulée', 'remplace' => 'Attestation remplacée'][$resultat['statut']] }}</h1>
            <dl>
                <dt>Établissement émetteur</dt><dd>{{ $resultat['etablissement'] }}</dd>
                <dt>Document</dt><dd>{{ $resultat['type'] }}</dd>
                <dt>Référence</dt><dd>{{ $resultat['reference'] }}</dd>
                <dt>Date d’émission</dt><dd>{{ $resultat['date'] }}</dd>
            </dl>
            @if($resultat['fictif'])
                <p>Exercice sur données fictives. Ce document ne certifie aucun diplôme.</p>
            @elseif($resultat['statut'] === 'valide')
                <p>Comparez la référence et la date avec votre exemplaire. Pour confirmer l’identité du titulaire, contactez l’établissement.</p>
            @else
                <p>Ce document n’est plus valable. Demandez un exemplaire à jour au titulaire.</p>
            @endif
        @else
            <h1>Attestation non vérifiable</h1>
            <p>Vérifiez le lien du QR ou contactez l’établissement émetteur.</p>
        @endif
        <footer><b>KLASSCI</b> · Ce contrôle porte sur l’attestation émise par l’établissement. Il ne certifie ni une équivalence ni une accréditation.</footer>
    </article>
</main>
</body>
</html>
