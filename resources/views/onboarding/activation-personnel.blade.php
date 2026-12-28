<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Activer mon compte du personnel · KLASSCI</title>
    <link rel="stylesheet" href="{{ asset('css/school-onboarding.css') }}?v={{ @filemtime(public_path('css/school-onboarding.css')) ?: '1' }}">
    <style>
        * {box-sizing:border-box}
        body {font:1rem/1.55 system-ui,sans-serif;margin:0}
        input,button {font:inherit}
        .ob-wrap {max-width:32rem}
        .ob-field {margin:1rem 0}
    </style>
</head>
<body class="ob">
<main class="ob-wrap">
    <p class="ob-meta">KLASSCI · Espace du personnel</p>
    <section class="ob-sheet">
        @if($active ?? false)
            <h1>Votre compte est activé</h1>
            <p>Utilisez l’adresse qui a reçu votre invitation pour vous connecter.</p>
            <a class="ob-primary" href="{{ route('login') }}">Me connecter</a>
        @else
            <h1>Activez votre compte</h1>
            <p id="consigne">Choisissez au moins 8 caractères avec des lettres et des chiffres. Gardez ce mot de passe pour vous.</p>
            @isset($message)<p role="alert">{{ $message }}</p>@endisset
            <form method="post" action="{{ route('onboarding.personnel.activer') }}">
                @csrf
                <label class="ob-field" id="cle-invitation">
                    Code après le signe # dans votre lien d’invitation
                    <input name="invitation" value="{{ $invitation ?? '' }}" required maxlength="64" autocomplete="off">
                </label>
                <label class="ob-field">
                    Mot de passe
                    <input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="consigne">
                </label>
                <label class="ob-field">
                    Confirmer le mot de passe
                    <input type="password" name="password_confirmation" required minlength="8" maxlength="72" autocomplete="new-password">
                </label>
                <button class="ob-primary">Activer mon compte</button>
            </form>
            <script>
            (() => {
                const code = document.querySelector('[name=invitation]');
                if (/^#[a-zA-Z0-9]{64}$/.test(location.hash)) {
                    code.value = location.hash.substring(1);
                    history.replaceState(null, '', location.pathname);
                }
                if (code.value) document.getElementById('cle-invitation').style.display = 'none';
            })();
            </script>
        @endif
    </section>
</main>
</body>
</html>
