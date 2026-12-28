@inject('creationPersonnel', 'App\Services\Personnel\CreationPersonnel')
@inject('invitationsService', 'App\Services\Personnel\InvitationsPersonnel')
@php
    $acteur = auth()->user();
    $fonctions = $creationPersonnel->ouvert($acteur) ? $creationPersonnel->fonctions($acteur) : [];
    $brouillon = $creationPersonnel->brouillon($acteur);
    $saisie = fn ($nom) => old($nom, $brouillon[$nom] ?? '');
    $invitations = $fonctions ? $invitationsService->enAttente($acteur, $fonctions) : null;
@endphp
<h1>Qui souhaitez-vous inviter ?</h1>
<p>Ajoutez une personne à l’équipe de {{ $creationPersonnel->ecole() }}. Vous pourrez aussi le faire plus tard.</p>
@if($fonctions)
    <div class="ob-actions">
        <button type="button" class="ob-secondary" data-open-nanan>Demander à Nanan</button>
        <span>ou</span>
        <a href="#fiche-personnel" class="ob-secondary" id="ouvrir-fiche" aria-controls="fiche-personnel">Remplir le formulaire</a>
    </div>
    <div role="status" class="my-3" id="resultat-personnel"></div>
    <form id="fiche-personnel" action="{{ route('onboarding.personnel.creer') }}" method="post"
          data-brouillon="{{ route('onboarding.personnel.brouillon') }}" autocomplete="off">
        @csrf
        <div class="ob-grid">
            <label class="ob-field">Fonction
                <select name="fonction" required>
                    <option value="">Choisir une fonction</option>
                    @foreach($fonctions as $code => $libelle)
                        <option value="{{ $code }}" @selected($saisie('fonction') === $code)>{{ $libelle }}</option>
                    @endforeach
                </select>
            </label>
            <label class="ob-field">Nom complet
                <input name="nom" maxlength="150" value="{{ $saisie('nom') }}" required>
            </label>
            <label class="ob-field">Adresse e-mail individuelle
                <input name="email" type="email" maxlength="255" value="{{ $saisie('email') }}" required>
            </label>
            <label class="ob-field">Téléphone <span id="tel-personnel-hint" class="small">Obligatoire pour un enseignant</span>
                <input name="telephone" type="tel" maxlength="20" value="{{ $saisie('telephone') }}">
            </label>
            <label class="ob-field" data-enseignant>Spécialité de l’enseignant
                <input name="specialite" maxlength="255" value="{{ $saisie('specialite') }}">
            </label>
            <label class="ob-field" data-enseignant>Régime de l’enseignant
                <select name="regime">
                    <option value="">Choisir un régime</option>
                    @foreach(\App\Enums\TeacherRegime::cases() as $regime)
                        <option value="{{ $regime->value }}" @selected($saisie('regime') === $regime->value)>{{ $regime->label() }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <p class="mt-3">Vérifiez l’adresse et la fonction avant de créer le compte. Votre collègue recevra un lien valable 24 heures pour choisir son mot de passe.</p>
        <button class="ob-primary" type="submit">Créer le compte</button>
    </form>
    <div class="mt-4" id="invitations-personnel">
        @include('onboarding.invitations-personnel')
    </div>
    <script>
    (() => {
        const fiche = document.getElementById('fiche-personnel');
        const ouvrir = document.getElementById('ouvrir-fiche');
        const resultat = document.getElementById('resultat-personnel');
        const champs = fiche.elements;
        function actualiserFonction() {
            const prof = champs.fonction.value === 'enseignant';
            fiche.querySelectorAll('[data-enseignant]').forEach(label => {
                label.hidden = !prof;
                const input = label.querySelector('input, select');
                input.required = prof;
                input.disabled = !prof;
            });
            champs.telephone.required = prof;
            document.getElementById('tel-personnel-hint').textContent = prof ? 'Obligatoire' : 'Facultatif';
        }
        function afficher(visible) {
            fiche.hidden = !visible;
            ouvrir.setAttribute('aria-expanded', String(visible));
        }
        actualiserFonction();
        afficher(@json($errors->any() || !empty($brouillon)));
        champs.fonction.addEventListener('change', actualiserFonction);
        let attente = false;
        ouvrir.addEventListener('click', async event => {
            event.preventDefault();
            if (attente) return;
            attente = true;
            afficher(true);
            try {
                const reponse = await fetch(fiche.dataset.brouillon, {headers: {'Accept':'application/json'}, cache:'no-store'});
                if (!reponse.ok) throw new Error();
                const brouillon = await reponse.json();
                for (const nom of ['fonction','nom','email','telephone','specialite','regime']) {
                    if (typeof brouillon[nom] === 'string' && !champs[nom].value) champs[nom].value = brouillon[nom];
                }
            } catch {
                resultat.textContent = 'Brouillon indisponible. Vous pouvez remplir le formulaire directement.';
            } finally {
                attente = false;
                actualiserFonction();
                (fiche.querySelector(':invalid') || champs.fonction).focus();
            }
        });
        fiche.addEventListener('submit', () => { fiche.querySelector('[type=submit]').disabled = true; });
        if (fiche.querySelector('[autofocus]')) fiche.querySelector('[autofocus]').focus();
        document.addEventListener('klassci:personnel-cree', async event => {
            resultat.textContent = event.detail.message;
            afficher(false);
            for (const nom of ['fonction','nom','email','telephone','specialite','regime']) champs[nom].value = '';
            actualiserFonction();
            try {
                const reponse = await fetch(@json(route('onboarding.personnel.attente')), {headers: {'X-Requested-With':'XMLHttpRequest'}, cache:'no-store'});
                if (!reponse.ok || reponse.redirected) throw new Error();
                document.getElementById('invitations-personnel').innerHTML = await reponse.text();
            } catch {
                resultat.textContent += ' Actualisez la page pour revoir les invitations.';
            }
        });
    })();
    </script>
@else
    <p role="status">Aucune fonction disponible pour votre compte. Vous pouvez poursuivre la configuration.</p>
@endif
