<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Mise en route avec Nanan') · KLASSCI</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/assistant.css') }}?v={{ @filemtime(public_path('css/assistant.css')) ?: '1' }}">
    @yield('styles')
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('css/school-onboarding.css') }}?v={{ @filemtime(public_path('css/school-onboarding.css')) ?: '1' }}">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/@alpinejs/focus@3.17.4/dist/cdn.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.17.4/dist/cdn.min.js"></script>
</head>
<body class="ob">
<header class="ob-bar">
    <strong>KLASSCI</strong>
    @if($demo ?? false)
        <form method="post" action="{{ route('demo.action','reset') }}">@csrf<button class="ob-secondary">Recommencer</button></form>
        <a class="ob-secondary" href="{{ route('esbtp.settings.index') }}">Quitter</a>
    @else
    <button type="button" class="ob-secondary" data-open-nanan aria-haspopup="dialog">Parler à Nanan</button>
    <form method="post" action="{{ route('logout') }}">@csrf<button class="ob-secondary">Quitter</button></form>
    @endif
</header>
<main class="{{ request()->attributes->get('school_setup') ? 'container-fluid' : 'ob-wrap' }}">
    @foreach(['success', 'warning', 'error'] as $key)
        @if(session($key))
            <div role="status" class="alert alert-{{ $key === 'error' ? 'danger' : $key }}">{{ session($key) }}</div>
        @endif
    @endforeach
    @if($errors->any())
        <div role="alert" class="alert alert-danger">
            @foreach($errors->all() as $message)<div>{{ $message }}</div>@endforeach
        </div>
    @endif
    @yield('content')
</main>
@unless($demo ?? false)
<x-chatbot.assistant />
@endunless
@yield('scripts')
@stack('scripts')
<script>
document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-open-nanan]');
    if (!trigger) return;
    const panel = document.querySelector('.ast-panel');
    const observer = new MutationObserver(() => {
        if (panel.style.display === 'none') {
            observer.disconnect();
            trigger.focus();
        }
    });
    observer.observe(panel, {attributes:true, attributeFilter:['style']});
    document.querySelector('.ast-launcher').click();
});
</script>
</body>
</html>
