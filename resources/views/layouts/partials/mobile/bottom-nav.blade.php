{{--
    Navigation basse du shell mobile (et rail latéral sur tablette 768–1023px).
    Rendue depuis `$mobileProfile` et `$mobileShellEnabled` (partagés par App\View\Composers\MobileShellComposer,
    profils canoniques : App\Services\Mobile\MobileProfileResolver::PROFILS). Sans profil connu, rien n'est rendu.

    Chaque entrée est gardée par (a) Route::has() et (b) la permission EXISTANTE du registre
    (config/permissions.php) quand une permission évidente existe — jamais de 403 visible.
    L'onglet « Plus » ouvre la feuille m-sheet `m-plus` (profil, raccourcis, déconnexion).
    Pour le superAdmin, si la route `mobile.profil` existe (outil de démonstration), la feuille
    propose un sélecteur des profils déclarables (form POST).
--}}
@php
    $mUser = auth()->user();
    $mAcademicDisplay = app(\App\Services\AcademicDisplay::class);
    $mProfil = $mobileProfile ?? null;
    if (!\App\Services\Mobile\MobileProfileResolver::estUnProfil(is_string($mProfil) ? $mProfil : null)) {
        $mProfil = null;
    }
    if (isset($mobileShellEnabled) && !$mobileShellEnabled) {
        $mProfil = null;
    }

    $mItems = [];
    if ($mUser && $mProfil) {
        $r = fn (string $name) => Route::has($name);
        $on = fn ($patterns) => request()->routeIs($patterns);

        switch ($mProfil) {
            case 'caissier':
                $mItems = [
                    ['label' => 'Accueil', 'icon' => 'home', 'href' => $r('dashboard') ? route('dashboard') : null, 'on' => $on('dashboard'), 'show' => true],
                    ['label' => 'Encaisser', 'icon' => 'cash', 'href' => $r('esbtp.paiements.create') ? route('esbtp.paiements.create') : null, 'on' => $on('esbtp.paiements.create'), 'show' => $mUser->can('paiements.create')],
                    ['label' => 'Encaissements', 'icon' => 'list', 'href' => $r('esbtp.paiements.index') ? route('esbtp.paiements.index') : null, 'on' => $on(['esbtp.paiements.index', 'esbtp.paiements.show']), 'show' => $mUser->canAny(['paiements.view', 'paiements.view_own'])],
                    ['label' => 'Ma caisse', 'icon' => 'wallet', 'href' => $r('esbtp.caisse.ma-caisse') ? route('esbtp.caisse.ma-caisse') : null, 'on' => $on('esbtp.caisse.*'), 'show' => $mUser->canAny(['cash_session.manage', 'module.caisse.access'])],
                    ['label' => 'Plus', 'icon' => 'menu', 'sheet' => 'm-plus', 'on' => false, 'show' => true],
                ];
                break;
            case 'comptable':
                $mItems = [
                    ['label' => 'Tableau', 'icon' => 'grid', 'href' => $r('esbtp.comptabilite.dashboard') ? route('esbtp.comptabilite.dashboard') : null, 'on' => $on('esbtp.comptabilite.dashboard'), 'show' => $mUser->canAny(['comptabilite.access', 'comptabilite.dashboard.view'])],
                    ['label' => 'Paiements', 'icon' => 'cash', 'href' => $r('esbtp.paiements.index') ? route('esbtp.paiements.index') : null, 'on' => $on(['esbtp.paiements.index', 'esbtp.paiements.show']), 'show' => $mUser->canAny(['paiements.view', 'paiements.view_own'])],
                    ['label' => 'Recouvrer', 'icon' => 'phone', 'href' => $r('esbtp.comptabilite.recouvrement.index') ? route('esbtp.comptabilite.recouvrement.index') : null, 'on' => $on('esbtp.comptabilite.recouvrement.*'), 'show' => $mUser->can('comptabilite.recouvrement.access')],
                    ['label' => 'Journal', 'icon' => 'book', 'href' => $r('esbtp.comptabilite.journal-caisse.index') ? route('esbtp.comptabilite.journal-caisse.index') : null, 'on' => $on('esbtp.comptabilite.journal-caisse.*'), 'show' => $mUser->can('comptabilite.journal.view')],
                    ['label' => 'Plus', 'icon' => 'menu', 'sheet' => 'm-plus', 'on' => false, 'show' => true],
                ];
                break;
            case 'etudiant':
                $mItems = [
                    ['label' => 'Accueil', 'icon' => 'home', 'href' => $r('dashboard') ? route('dashboard') : null, 'on' => $on('dashboard'), 'show' => true],
                    ['label' => 'Notes', 'icon' => 'list', 'href' => $r('esbtp.mes-notes.index') ? route('esbtp.mes-notes.index') : null, 'on' => $on('esbtp.mes-notes.*'), 'show' => $mUser->canAny(['notes.view_own', 'notes.view'])],
                    ['label' => 'EDT', 'icon' => 'cal', 'href' => $r('esbtp.mon-emploi-temps.index') ? route('esbtp.mon-emploi-temps.index') : null, 'on' => $on('esbtp.mon-emploi-temps.*'), 'show' => $mUser->canAny(['timetables.view_own', 'timetables.view'])],
                    ['label' => 'Absences', 'icon' => 'clock', 'href' => $r('esbtp.mes-absences.index') ? route('esbtp.mes-absences.index') : null, 'on' => $on('esbtp.mes-absences.*'), 'show' => $mUser->canAny(['attendances.view_own', 'attendances.view'])],
                    ['label' => 'Plus', 'icon' => 'menu', 'sheet' => 'm-plus', 'on' => false, 'show' => true],
                ];
                break;
            case 'enseignant':
                $mItems = [
                    ['label' => 'Accueil', 'icon' => 'home', 'href' => $r('teacher.dashboard') ? route('teacher.dashboard') : null, 'on' => $on('teacher.dashboard'), 'show' => true],
                    ['label' => 'EDT', 'icon' => 'cal', 'href' => $r('teacher.timetable') ? route('teacher.timetable') : null, 'on' => $on('teacher.timetable'), 'show' => true],
                    ['label' => 'Appel', 'icon' => 'hand', 'href' => $r('teacher.dashboard') ? route('teacher.dashboard') . '#pending-roll-calls' : null, 'on' => false, 'show' => true],
                    ['label' => 'Notes', 'icon' => 'pen', 'href' => $r('teacher.grades') ? route('teacher.grades') : null, 'on' => $on('teacher.grades*'), 'show' => true],
                    ['label' => 'Profil', 'icon' => 'user', 'href' => $r('teacher.profile') ? route('teacher.profile') : null, 'on' => $on('teacher.profile*'), 'show' => true],
                ];
                break;
            case 'technique':
                // Pages du service technique : gardees par le role serviceTechnique
                // ou par une permission (abonnement) ; chaque onglet passe donc par
                // la garde REELLE de sa route.
                $mTech = fn (string $route) => $r($route) && \App\Support\PorteDeRoute::ouverte($route, $mUser);
                $mItems = [
                    ['label' => 'Accueil', 'icon' => 'home', 'href' => $r('dashboard') ? route('dashboard') : null, 'on' => $on('dashboard'), 'show' => true],
                    ['label' => 'Abonnement', 'icon' => 'lock', 'href' => $mTech('esbtp.paywall-config.index') ? route('esbtp.paywall-config.index') : null, 'on' => $on('esbtp.paywall-config.*'), 'show' => true],
                    ['label' => 'Matricules', 'icon' => 'qr', 'href' => $mTech('esbtp.matricule-config.index') ? route('esbtp.matricule-config.index') : null, 'on' => $on('esbtp.matricule-config.*'), 'show' => true],
                    ['label' => 'Rôles', 'icon' => 'users', 'href' => $mTech('esbtp.roles-permissions.index') ? route('esbtp.roles-permissions.index') : null, 'on' => $on('esbtp.roles-permissions.*'), 'show' => true],
                    ['label' => 'Plus', 'icon' => 'menu', 'sheet' => 'm-plus', 'on' => false, 'show' => true],
                ];
                break;
            case 'scolarite':
                // Chaque entree passe par la garde REELLE de sa route (PorteDeRoute) :
                // les listes d'autorisations des routes scolarite et LMD divergent
                // entre elles, une copie ici se tromperait pour quelqu'un.
                // L'ordre suit le metier : qui porte la coordination ou la direction
                // des etudes sans gerer de dossiers (ni valider d'inscriptions : a ISLG,
                // les coordinateurs le font) travaille d'abord sur les classes,
                // les emplois du temps et les notes. Les trois premieres entrees
                // ouvertes deviennent des onglets, les autres vont dans « Plus ».
                $mScoPedago = $mUser->canAny(['identity.coordinate', 'identity.direct_studies'])
                    && ! $mUser->canAny(['identity.registrar', 'identity.registrar_clerk', 'identity.enrollment_officer', 'identity.school_manager', 'inscriptions.validate']);
                $mScoCatalogue = [
                    'inscriptions' => ['route' => 'esbtp.inscriptions.index', 'on' => 'esbtp.inscriptions.*', 'icon' => 'file', 'label' => 'Inscriptions', 'court' => 'Inscriptions'],
                    'etudiants' => ['route' => 'esbtp.etudiants.index', 'on' => 'esbtp.etudiants.*', 'icon' => 'users', 'label' => 'Étudiants', 'court' => 'Étudiants'],
                    'paiements' => ['route' => 'esbtp.paiements.index', 'on' => 'esbtp.paiements.*', 'icon' => 'cash', 'label' => 'Paiements', 'court' => 'Paiements'],
                    'classes' => ['route' => 'esbtp.classes.index', 'on' => 'esbtp.classes.*', 'icon' => 'grid', 'label' => 'Classes', 'court' => 'Classes'],
                    'edt' => ['route' => 'esbtp.emploi-temps.index', 'on' => 'esbtp.emploi-temps.*', 'icon' => 'cal', 'label' => 'Emplois du temps', 'court' => 'EDT'],
                    'notes' => ['route' => 'esbtp.notes.index', 'on' => 'esbtp.notes.*', 'icon' => 'list', 'label' => 'Notes', 'court' => 'Notes'],
                    // Des droits LMD seuls ne supposent pas notes.view (BTS).
                    // PorteDeRoute filtre aussi la garde de module et d'identité.
                    'notes_lmd' => ['route' => 'esbtp.lmd.notes.index', 'on' => 'esbtp.lmd.notes.*', 'icon' => 'list', 'label' => 'Notes LMD', 'court' => 'Notes LMD'],
                    'resultats_lmd' => ['route' => 'esbtp.lmd.resultats.index', 'on' => 'esbtp.lmd.resultats.*', 'icon' => 'grid', 'label' => 'Résultats LMD', 'court' => 'Résultats'],
                    'bulletins_lmd' => ['route' => 'esbtp.lmd.bulletins.index', 'on' => 'esbtp.lmd.bulletins.*', 'icon' => 'file', 'label' => 'Bulletins LMD', 'court' => 'Bulletins'],
                    'ue' => ['route' => 'esbtp.lmd.ue.index', 'on' => 'esbtp.lmd.ue.*', 'icon' => 'book', 'label' => 'UE et ECUE (LMD)', 'court' => 'UE'],
                    'parcours' => ['route' => 'esbtp.lmd.parcours-domain.index', 'on' => 'esbtp.lmd.parcours-domain.*', 'icon' => 'scale', 'label' => 'Parcours LMD', 'court' => 'Parcours'],
                    'evaluations' => ['route' => 'esbtp.evaluations.index', 'on' => 'esbtp.evaluations.*', 'icon' => 'pen', 'label' => 'Évaluations', 'court' => 'Évaluations'],
                    'bulletins' => ['route' => 'esbtp.bulletins.index', 'on' => 'esbtp.bulletins.*', 'icon' => 'file', 'label' => 'Bulletins', 'court' => 'Bulletins'],
                    'annonces' => ['route' => 'esbtp.annonces.index', 'on' => 'esbtp.annonces.*', 'icon' => 'msg', 'label' => 'Annonces', 'court' => 'Annonces'],
                    'filieres' => ['route' => 'esbtp.filieres.index', 'on' => 'esbtp.filieres.*', 'icon' => 'book', 'label' => 'Filières', 'court' => 'Filières'],
                ];
                $mScoOrdre = $mScoPedago
                    ? ['classes', 'edt', 'notes', 'notes_lmd', 'ue', 'evaluations', 'bulletins', 'resultats_lmd', 'bulletins_lmd', 'etudiants', 'inscriptions', 'parcours', 'annonces', 'filieres', 'paiements']
                    : ['inscriptions', 'etudiants', 'paiements', 'classes', 'ue', 'edt', 'notes', 'notes_lmd', 'bulletins', 'bulletins_lmd', 'evaluations', 'resultats_lmd', 'parcours', 'annonces', 'filieres'];
                $mScoOuverts = [];
                foreach ($mScoOrdre as $cle) {
                    $lien = $mScoCatalogue[$cle];
                    if ($mAcademicDisplay->allowsRoute($lien['route']) && $r($lien['route']) && \App\Support\PorteDeRoute::ouverte($lien['route'], $mUser)) {
                        $mScoOuverts[] = $lien;
                    }
                }
                $mScoReste = array_slice($mScoOuverts, 3);
                $mItems = [['label' => 'Accueil', 'icon' => 'home', 'href' => $r('dashboard') ? route('dashboard') : null, 'on' => $on(['dashboard', 'dashboard.*']), 'show' => true]];
                foreach (array_slice($mScoOuverts, 0, 3) as $lien) {
                    $mItems[] = ['label' => $lien['court'], 'icon' => $lien['icon'], 'href' => route($lien['route']), 'on' => $on($lien['on']), 'show' => true];
                }
                $mItems[] = ['label' => 'Plus', 'icon' => 'menu', 'sheet' => 'm-plus', 'on' => false, 'show' => true];
                break;
        }

        $mItems = array_values(array_filter($mItems, fn ($it) => $it['show'] && (isset($it['sheet']) || !empty($it['href']))));
    }

    $mHasPlus = collect($mItems)->contains(fn ($it) => isset($it['sheet']));
    // Pastille de l'onglet actif (une seule) : index posé en CSS pour que la première
    // image de la page soit déjà juste, et que la transition de vue la morphe.
    $mOnIndex = collect($mItems)->search(fn ($it) => (bool) $it['on']);
    $mOnIndex = $mOnIndex === false ? -1 : (int) $mOnIndex;
    $mCanSwitch = $mUser && $mUser->hasRole('superAdmin') && Route::has('mobile.profil');
    // Libellés courts pour l'affichage (la liste canonique vient du resolver).
    $mProfilLabels = ['caissier' => 'Caisse', 'comptable' => 'Comptabilité', 'etudiant' => 'Étudiant', 'enseignant' => 'Enseignant', 'scolarite' => 'Scolarité'];
    // Le sélecteur du superAdmin ne propose que les profils déclarables :
    // « technique » se lit sur le rôle, le superAdmin n'y verrait pas les pages du technicien.
    $mProfilLabels = array_intersect_key($mProfilLabels, array_flip(\App\Services\Mobile\MobileProfileResolver::PROFILS_DECLARABLES));
    $mRoleLabel = $mProfil === 'technique' ? 'Service technique' : ($mProfil ? ($mProfilLabels[$mProfil] ?? '') : '');
@endphp

@if($mUser && $mProfil && count($mItems))
    {{-- Onglets bas (mobile) --}}
    <nav class="m-bottomnav" aria-label="Navigation principale">
        <span class="m-bottomnav-pill {{ $mOnIndex < 0 ? 'is-hidden' : '' }}" aria-hidden="true" style="--m-pill-i: {{ max($mOnIndex, 0) }}; --m-pill-n: {{ count($mItems) }};"></span>
        @foreach($mItems as $it)
            @if(isset($it['sheet']))
                <button type="button"
                        aria-label="{{ $it['label'] }}"
                        aria-haspopup="dialog"
                        aria-controls="m-sheet-{{ $it['sheet'] }}"
                        onclick="window.dispatchEvent(new CustomEvent('m-sheet:open', { detail: { id: '{{ $it['sheet'] }}' } }))">
                    <x-m.icon :name="$it['icon']" />
                    {{ $it['label'] }}
                </button>
            @else
                <a href="{{ $it['href'] }}"
                   class="{{ $it['on'] ? 'on' : '' }}"
                   aria-label="{{ $it['label'] }}"
                   @if($it['on']) aria-current="page" @endif>
                    <x-m.icon :name="$it['icon']" />
                    {{ $it['label'] }}
                </a>
            @endif
        @endforeach
    </nav>

    {{-- Rail latéral (tablette 768–1023px) --}}
    <aside class="m-rail" aria-label="Navigation principale">
        {{-- La marque de l'application, pas l'initiale de l'école : sur tablette la barre
             latérale est un tiroir fermé, ce rail est le seul endroit où KLASSCI se lit. --}}
        <div class="logo" aria-hidden="true"><img src="{{ asset('images/LOGO-KLASSCI-PNG.png') }}" alt=""></div>
        <nav>
            @foreach($mItems as $it)
                @if(isset($it['sheet']))
                    <button type="button"
                            aria-label="{{ $it['label'] }}"
                            aria-haspopup="dialog"
                            aria-controls="m-sheet-{{ $it['sheet'] }}"
                            onclick="window.dispatchEvent(new CustomEvent('m-sheet:open', { detail: { id: '{{ $it['sheet'] }}' } }))">
                        <x-m.icon :name="$it['icon']" />
                        {{ $it['label'] }}
                    </button>
                @else
                    <a href="{{ $it['href'] }}" class="{{ $it['on'] ? 'on' : '' }}" @if($it['on']) aria-current="page" @endif>
                        <x-m.icon :name="$it['icon']" />
                        {{ $it['label'] }}
                    </a>
                @endif
            @endforeach
        </nav>
    </aside>

    {{-- Feuille « Plus » --}}
    @if($mHasPlus)
        <x-m.sheet id="m-plus" title="Plus" :sub="trim($mUser->name . ($mRoleLabel ? ' · ' . $mRoleLabel : ''))">
            <div class="m-menu">
                @can('system.manage')
                    <a href="{{ route('esbtp.settings.academic-display.index') }}"><x-m.icon name="settings" />Systèmes académiques<span class="ch"><x-m.icon name="chr" /></span></a>
                @endcan
                @if($mAcademicDisplay->allows('lmd'))
                @if($mUser->can('module.lmd.access') && $mUser->can('diplomes.view'))
                    <a href="{{ route('esbtp.diplomes.index') }}"><x-m.icon name="file" />Registre des diplômes LMD<span class="ch"><x-m.icon name="chr" /></span></a>
                @endif
                @if($mProfil === 'etudiant' && $mUser->can('diplomes.request_own'))
                    <a href="{{ route('esbtp.diplomes.mes') }}"><x-m.icon name="file" />Mes attestations LMD<span class="ch"><x-m.icon name="chr" /></span></a>
                @endif
                @if($mUser->can('module.lmd.access') && $mUser->can('diplomes.templates'))
                    <a href="{{ route('esbtp.diplomes.modeles.index') }}"><x-m.icon name="file" />Modèles d’attestations et PV LMD<span class="ch"><x-m.icon name="chr" /></span></a>
                @endif
                @endif
                @if($mProfil === 'comptable')
                    @if(Route::has('esbtp.comptabilite.relances.index'))
                        @canany(['comptabilite.access', 'comptabilite.relances.send'])
                            <a href="{{ route('esbtp.comptabilite.relances.index') }}" class="{{ request()->routeIs('esbtp.comptabilite.relances.*') ? 'on' : '' }}">
                                <x-m.icon name="bell" />Relances<span class="ch"><x-m.icon name="chr" /></span>
                            </a>
                        @endcanany
                    @endif
                    @if(Route::has('esbtp.comptabilite.reconciliation.index'))
                        @can('comptabilite.reconciliation.view')
                            <a href="{{ route('esbtp.comptabilite.reconciliation.index') }}" class="{{ request()->routeIs('esbtp.comptabilite.reconciliation.*') ? 'on' : '' }}">
                                <x-m.icon name="scale" />Réconciliation<span class="ch"><x-m.icon name="chr" /></span>
                            </a>
                        @endcan
                    @endif
                    @if(Route::has('esbtp.comptabilite.analytics.index'))
                        @can('comptabilite.analytics.view')
                            <a href="{{ route('esbtp.comptabilite.analytics.index') }}" class="{{ request()->routeIs('esbtp.comptabilite.analytics.*') ? 'on' : '' }}">
                                <x-m.icon name="chart" />Analyses<span class="ch"><x-m.icon name="chr" /></span>
                            </a>
                        @endcan
                    @endif
                    @if(Route::has('esbtp.comptabilite.salaires.index'))
                        @can('comptabilite.salaires.view')
                            <a href="{{ route('esbtp.comptabilite.salaires.index') }}" class="{{ request()->routeIs('esbtp.comptabilite.salaires.*') ? 'on' : '' }}">
                                <x-m.icon name="users" />Paie<span class="ch"><x-m.icon name="chr" /></span>
                            </a>
                        @endcan
                    @endif
                    @if(Route::has('esbtp.frais.index'))
                        @can('frais.view')
                            <a href="{{ route('esbtp.frais.index') }}" class="{{ request()->routeIs('esbtp.frais.*') ? 'on' : '' }}">
                                <x-m.icon name="file" />Frais<span class="ch"><x-m.icon name="chr" /></span>
                            </a>
                        @endcan
                    @endif
                @elseif($mProfil === 'etudiant')
                    @if(Route::has('esbtp.mon-bulletin.index'))
                        @canany(['bulletins.view_own', 'bulletins.view'])
                            <a href="{{ route('esbtp.mon-bulletin.index') }}" class="{{ request()->routeIs('esbtp.mon-bulletin.*') ? 'on' : '' }}">
                                <x-m.icon name="file" />Mon bulletin<span class="ch"><x-m.icon name="chr" /></span>
                            </a>
                        @endcanany
                    @endif
                    @if(Route::has('esbtp.mes-paiements.index'))
                        @canany(['profile.view_own', 'notes.view_own'])
                            <a href="{{ route('esbtp.mes-paiements.index') }}" class="{{ request()->routeIs('esbtp.mes-paiements.*') ? 'on' : '' }}">
                                <x-m.icon name="wallet" />Mes paiements<span class="ch"><x-m.icon name="chr" /></span>
                            </a>
                        @endcanany
                    @endif
                    @if(Route::has('esbtp.mes-annonces.index'))
                        @can('annonces.view')
                            <a href="{{ route('esbtp.mes-annonces.index') }}" class="{{ request()->routeIs('esbtp.mes-annonces.*') ? 'on' : '' }}">
                                <x-m.icon name="msg" />Annonces<span class="ch"><x-m.icon name="chr" /></span>
                            </a>
                        @endcan
                    @endif
                    @if(Route::has('esbtp.mon-profil.index'))
                        @canany(['profile.view_own', 'students.view'])
                            <a href="{{ route('esbtp.mon-profil.index') }}" class="{{ request()->routeIs('esbtp.mon-profil.*') ? 'on' : '' }}">
                                <x-m.icon name="user" />Mon profil<span class="ch"><x-m.icon name="chr" /></span>
                            </a>
                        @endcanany
                    @endif
                    @if(Route::has('esbtp.preferences.index'))
                        <a href="{{ route('esbtp.preferences.index') }}" class="{{ request()->routeIs('esbtp.preferences.*') ? 'on' : '' }}">
                            <x-m.icon name="settings" />Préférences<span class="ch"><x-m.icon name="chr" /></span>
                        </a>
                    @endif
                @elseif($mProfil === 'technique')
                    @foreach([
                        ['esbtp.bulletin-style.index', 'esbtp.bulletin-style.*', 'file', 'Style des bulletins'],
                        ['esbtp.reclamations-notes.index', 'esbtp.reclamations-notes.*', 'scale', 'Réclamations de notes'],
                    ] as [$mRoute, $mOn, $mIcone, $mLibelle])
                        @if(Route::has($mRoute) && \App\Support\PorteDeRoute::ouverte($mRoute, $mUser))
                            <a href="{{ route($mRoute) }}" class="{{ request()->routeIs($mOn) ? 'on' : '' }}">
                                <x-m.icon :name="$mIcone" />{{ $mLibelle }}<span class="ch"><x-m.icon name="chr" /></span>
                            </a>
                        @endif
                    @endforeach
                    <button type="button" x-on:click="hide(); document.getElementById('sidebar-toggle')?.click();">
                        <x-m.icon name="menu" />Tout le menu<span class="ch"><x-m.icon name="chr" /></span>
                    </button>
                @elseif($mProfil === 'scolarite')
                    @if(Route::has('esbtp.inscriptions.create') && \App\Support\PorteDeRoute::ouverte('esbtp.inscriptions.create', $mUser))
                        <a href="{{ route('esbtp.inscriptions.create') }}" class="{{ request()->routeIs('esbtp.inscriptions.create') ? 'on' : '' }}">
                            <x-m.icon name="plus" />Nouvelle inscription<span class="ch"><x-m.icon name="chr" /></span>
                        </a>
                    @endif
                    @foreach($mScoReste ?? [] as $lien)
                        <a href="{{ route($lien['route']) }}" class="{{ request()->routeIs($lien['on']) ? 'on' : '' }}">
                            <x-m.icon :name="$lien['icon']" />{{ $lien['label'] }}<span class="ch"><x-m.icon name="chr" /></span>
                        </a>
                    @endforeach
                    <button type="button" x-on:click="hide(); document.getElementById('sidebar-toggle')?.click();">
                        <x-m.icon name="menu" />Tout le menu<span class="ch"><x-m.icon name="chr" /></span>
                    </button>
                @endif

                @if(Route::has('logout'))
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit">
                            <x-m.icon name="logout" />Se déconnecter<span class="ch"><x-m.icon name="chr" /></span>
                        </button>
                    </form>
                @endif
            </div>

            @if($mCanSwitch)
                {{-- Outil de démonstration (superAdmin) : basculer le profil mobile --}}
                <form method="POST" action="{{ route('mobile.profil') }}" class="m-field">
                    @csrf
                    <label for="m-profil-switch">Voir l’application comme</label>
                    <div class="m-seg" id="m-profil-switch" role="group" aria-label="Profil mobile">
                        @foreach($mProfilLabels as $key => $label)
                            <button type="submit" name="profil" value="{{ $key }}" class="{{ $mProfil === $key ? 'on' : '' }}" @if($mProfil === $key) aria-pressed="true" @endif>{{ $label }}</button>
                        @endforeach
                    </div>
                </form>
            @endif
        </x-m.sheet>
    @endif
@endif
