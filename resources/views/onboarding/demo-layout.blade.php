<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $steps[$step] }} · Démonstration KLASSCI</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    @include('install.styles')
    <link rel="stylesheet" href="{{ asset('css/demo-nanan.css') }}?v={{ filemtime(public_path('css/demo-nanan.css')) }}">
</head>
<body>
<main class="install-shell">
    <div class="install-topbar">
        <div class="brand">
            <img class="brand-logo" src="{{ asset('images/LOGO-KLASSCI-PNG.png') }}" alt="">
            <div><p class="brand-title">KLASSCI</p><p class="brand-subtitle">Assistant de mise en service</p></div>
        </div>
        <form method="post" action="{{ route('demo.action','reset') }}">@csrf
            <button class="btn btn-secondary">Recommencer</button>
            <a class="btn btn-secondary" href="{{ route('esbtp.settings.index') }}">Quitter</a>
        </form>
    </div>
    <section class="install-console">
        <header class="install-hero">
            <div class="hero-main">
                <div>
                    <p class="hero-kicker"><i class="fas fa-building-columns"></i> Démonstration · <strong>Institut KLASSCI</strong></p>
                    <h1 class="hero-title">Mise en service avec Nanan</h1>
                    <p class="hero-copy">L’installation est terminée. Préparons ensemble votre première rentrée.</p>
                </div>
                <div class="hero-progress" style="--install-progress: {{ $i * 20 }}%">
                    <div class="hero-progress-label"><span>Progression</span><strong>{{ $i }} / 5</strong></div>
                    <div class="hero-meter"><i></i></div>
                </div>
            </div>
        </header>
        <nav class="stepper" aria-label="Étapes de mise en service">
            @foreach($steps as $key=>$label)
                <div class="step {{ $key===$step ? 'is-active' : ($loop->iteration<$i ? 'is-complete' : '') }}" aria-current="{{ $key===$step ? 'step' : 'false' }}">
                    <span class="step-icon"><i class="fas fa-{{ $loop->iteration<$i ? 'check' : ['graduation-cap','calendar-days','user-graduate','users','flag-checkered'][$loop->index] }}"></i></span>{{ $label }}
                </div>
            @endforeach
        </nav>
        <section class="install-stage grid-2">
            @yield('content')
            <aside class="card" id="dialogue" aria-label="Dialogue avec Nanan">
                <h2 class="section-title"><i class="fas fa-comments"></i> Nanan</h2>
                <div id="messages" role="log" aria-live="polite">
                    <p>{{ ['mode'=>'Bonjour ! Quelles formations proposez-vous ? Je peux vous aider à choisir.', 'academique'=>'Décrivez votre classe et je vous aiderai à remplir les champs.', 'inscription'=>'Voulez-vous simuler une inscription ou la reporter ?', 'personnel'=>'Quel rôle souhaitez-vous donner à Camille ?', 'bilan'=>'Relisons votre configuration. Que souhaitez-vous vérifier ?'][$step] }}</p>
                    @foreach($data['dialogue'] ?? [] as $message)
                        <p class="{{ $message['role'] }}">{{ $message['texte'] }}</p>
                    @endforeach
                </div>
                <form id="ask" data-step="{{ $step }}" method="post" action="{{ route('demo.dialogue') }}">
                    @csrf
                    <label for="question">Votre message</label>
                    <textarea class="input" id="question" name="message" rows="2" maxlength="900" placeholder="Posez votre question…" required></textarea>
                    <div role="status" id="feedback"></div>
                    <button class="btn btn-primary">Envoyer <i class="fas fa-arrow-up"></i></button>
                </form>
                <p class="hint">Dialogue IA réel. Utilisez uniquement des exemples fictifs. Aucun compte créé ni invitation envoyée.</p>
            </aside>
        </section>
        <footer class="install-footer">Simulation privée · Recommencer ou terminer efface les choix et la conversation de cette session.</footer>
    </section>
</main>
@stack('scripts')
<script defer src="{{ asset('js/demo-nanan.js') }}?v={{ filemtime(public_path('js/demo-nanan.js')) }}"></script>
</body>
</html>
