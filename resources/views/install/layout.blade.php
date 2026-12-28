<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') - Installation KLASSCI</title>
    <link rel="shortcut icon" href="{{ asset('images/LOGO-KLASSCI-PNG.png') }}" type="image/x-icon">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/vue@2.6.14/dist/vue.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
    @include('install.styles')
</head>
<body>
    @php
        $steps = [
            'install.index' => ['label' => 'Préparer', 'icon' => 'fa-clipboard-check'],
            'install.database' => ['label' => 'Base de données', 'icon' => 'fa-database'],
            'install.migration' => ['label' => 'Initialiser', 'icon' => 'fa-terminal'],
            'install.admin' => ['label' => 'Administrateur', 'icon' => 'fa-user-shield'],
            'install.complete' => ['label' => 'Finaliser', 'icon' => 'fa-lock'],
        ];
        $stepKeys = array_keys($steps);
        $currentRoute = collect($stepKeys)->first(fn ($route) => request()->routeIs($route)) ?? 'install.index';
        $currentIndex = array_search($currentRoute, $stepKeys, true);
        $currentIndex = $currentIndex === false ? 0 : $currentIndex;
        $progress = (($currentIndex + 1) / count($steps)) * 100;
        $host = request()->getHost();
        $tenantCode = strtolower(preg_replace('/[^a-z0-9-]+/', '-', explode('.', $host)[0] ?? 'tenant'));
        $tenantCode = trim($tenantCode, '-') ?: 'tenant';
        $tenantName = config('app.name');
        if (!$tenantName || in_array(strtolower($tenantName), ['laravel', 'klassci'], true)) {
            $tenantName = strtoupper($tenantCode) . ' KLASSCI';
        }
        $tenantUrl = request()->getSchemeAndHttpHost();
        $tenantDocumentRoot = 'public_html/' . $tenantCode . '/public';
    @endphp

    <main class="install-shell">
        <div class="install-topbar">
            <div class="brand">
                <img class="brand-logo" src="{{ asset('images/LOGO-KLASSCI-PNG.png') }}" alt="Logo KLASSCI">
                <div>
                    <p class="brand-title">KLASSCI</p>
                    <p class="brand-subtitle">Assistant de mise en service établissement</p>
                </div>
            </div>
            <a class="btn btn-secondary site-link" href="https://klassci.com" target="_blank" rel="noreferrer">
                Découvrir KLASSCI
                <i class="fas fa-arrow-up-right-from-square"></i>
            </a>
        </div>

        <section class="install-console">
            <header class="install-hero">
                <div class="hero-main">
                    <div>
                        <p class="hero-kicker"><i class="fas fa-building-columns"></i> Espace à configurer <strong>{{ $tenantName }}</strong></p>
                        <h1 class="hero-title">Dossier de mise en service</h1>
                        <p class="hero-copy">Un parcours guidé pour vérifier le serveur, connecter les données et ouvrir le premier accès de l’établissement.</p>
                    </div>
                    <div class="hero-progress" style="--install-progress: {{ $progress }}%;">
                        <div class="hero-progress-label">
                            <span>Progression</span>
                            <strong>{{ $currentIndex + 1 }} / {{ count($steps) }}</strong>
                        </div>
                        <div class="hero-meter"><i></i></div>
                    </div>
                </div>

                <aside class="server-passport" aria-label="Contexte du serveur">
                    <div class="passport-item"><span>Domaine détecté</span><strong>{{ $host }}</strong></div>
                    <div class="passport-item"><span>Dossier public attendu</span><code>{{ $tenantDocumentRoot }}</code></div>
                    <div class="passport-item"><span>URL publique</span><code>{{ $tenantUrl }}</code></div>
                </aside>
            </header>

            <nav class="stepper" aria-label="Étapes d’installation">
                @foreach($steps as $route => $step)
                    @php
                        $index = array_search($route, $stepKeys, true);
                        $isActive = request()->routeIs($route);
                        $isComplete = $index !== false && $index < $currentIndex;
                    @endphp
                    <div class="step {{ $isActive ? 'is-active' : '' }} {{ $isComplete ? 'is-complete' : '' }}" aria-current="{{ $isActive ? 'step' : 'false' }}">
                        <span class="step-icon"><i class="fas {{ $isComplete ? 'fa-check' : $step['icon'] }}"></i></span>
                        <span>{{ $step['label'] }}</span>
                    </div>
                @endforeach
            </nav>

            <section class="install-stage">
                <header class="stage-header">
                    <div class="stage-number"><i class="fas {{ $steps[$currentRoute]['icon'] }}"></i> Étape {{ $currentIndex + 1 }} sur {{ count($steps) }}</div>
                    <div class="stage-title">
                        <h1>@yield('hero_title', 'Installation du tenant')</h1>
                        <p>@yield('hero_copy', 'Configurez cet espace après la création du sous-domaine, du dossier cPanel et de la base MySQL.')</p>
                    </div>
                </header>

                <div class="install-content">@yield('content')</div>
            </section>

            <footer class="install-footer">
                <span><strong>Installation sécurisée</strong> · Les secrets ne sont jamais affichés dans les réponses.</span>
                <span>Les opérations techniques retournent un état JSON vérifiable.</span>
            </footer>
        </section>
    </main>

    <script>
        axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
        axios.defaults.headers.common['Accept'] = 'application/json';
        axios.defaults.headers.common['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]')?.content;

        window.klassciInstall = {
            defaults: {
                appName: @json($tenantName),
                appUrl: @json($tenantUrl),
                tenantCode: @json($tenantCode),
                documentRoot: @json($tenantDocumentRoot),
                host: @json($host)
            },
            message(error, fallback) {
                const data = error?.response?.data;
                if (data?.message) return data.message;
                if (data?.errors) return Object.values(data.errors).flat().join(' ');
                return fallback || 'Une erreur est survenue.';
            }
        };
    </script>
    @yield('scripts')
</body>
</html>
