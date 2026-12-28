@php
    $descriptions = [
        'actuel' => 'Retrouver les menus et formulaires habituels de l’école, sans filtre supplémentaire.',
        'bts' => 'Proposer les filières, les matières et les classes BTS.',
        'lmd' => 'Proposer les mentions, les parcours et les unités d’enseignement.',
        'mixte' => 'Proposer les deux systèmes, y compris si une seule branche est déjà ouverte.',
    ];
    $routeBase = 'esbtp.settings.academic-display.';
@endphp
@if($state['warning'] || $error)
    <div role="alert" class="alert alert-warning">{{ $error ?? $state['warning'] }}</div>
@endif
@if($target === null)
    <form method="post" action="{{ route($routeBase.'preview') }}">
        @csrf
        <div class="ac-body">
            <div class="ac-top">
                <i class="fas fa-graduation-cap" aria-hidden="true"></i>
                <h2 id="ac-heading" tabindex="-1">Quelles formations proposer dans KLASSCI ?</h2>
            </div>
            <p id="ac-description">Vous pourrez vérifier les changements avant de les appliquer à l’équipe.</p>
            <fieldset aria-describedby="ac-description">
                <legend class="visually-hidden">Affichage à prévisualiser</legend>
                @foreach($labels as $mode => $label)
                    <label class="ac-choice">
                        <input type="radio" name="mode" value="{{ $mode }}" required @checked($mode === $state['mode'])>
                        <span>
                            <strong>{{ $label }} @if($mode === $state['mode']) · En vigueur @elseif($mode === $state['previous']) · Précédent @endif</strong>
                            <small>{{ $descriptions[$mode] }}</small>
                        </span>
                    </label>
                @endforeach
            </fieldset>
        </div>
        <div class="ac-actions">
            <button type="submit" class="btn-acasi primary"><i class="fas fa-eye me-2" aria-hidden="true"></i>Prévisualiser</button>
        </div>
    </form>
    @if($state['previous'] && $state['previous'] !== $state['mode'])
        <form class="ac-actions" method="post" action="{{ route($routeBase.'preview') }}">
            @csrf
            <input type="hidden" name="mode" value="{{ $state['previous'] }}">
            <button type="submit" class="btn-acasi secondary">Préparer le retour à « {{ $labels[$state['previous']] }} »</button>
        </form>
    @endif
@else
    <div class="ac-body">
        <div class="ac-top">
            <i class="fas fa-eye" aria-hidden="true"></i>
            <h2 id="ac-heading" tabindex="-1">Aperçu · {{ $labels[$target] }}</h2>
        </div>
        @if($issues)
            <div role="alert" class="alert alert-warning">
                <strong>Changement bloqué. L’affichage reste inchangé.</strong>
                <ul class="mb-0">
                    @foreach($issues as $issue)
                        <li class="ac-issue">{{ $issue['message'] }}
                            @if($issue['url'])<a href="{{ $issue['url'] }}">Ouvrir le suivi</a>@endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @elseif(! $token && ! $error)
            <p role="status">Cet affichage est déjà en vigueur.</p>
        @endif
        <dl>
            <dt>Menus sur ordinateur et mobile</dt>
            <dd>{{ $descriptions[$target] }}
                @if($target === 'bts')La rubrique LMD disparaît de la navigation courante.
                @elseif($target === 'lmd')Les rubriques propres au BTS disparaissent de la navigation courante.
                @endif
            </dd>
            <dt>Nouvelles classes et inscriptions</dt>
            <dd>{{ match ($target) {
                'bts' => 'Le formulaire propose les niveaux BTS et leurs filières.',
                'lmd' => 'Le formulaire propose les niveaux de licence, master et doctorat. Une mention suffit pour une classe commune.',
                default => 'Le formulaire propose tous les niveaux actifs. Le niveau détermine les champs de la classe.',
            } }}</dd>
            <dt>Tableaux de bord et Nanan</dt>
            <dd>{{ match ($target) {
                'bts' => 'Les raccourcis de résultats et les propositions de création de classes concernent le BTS.',
                'lmd' => 'Les raccourcis de résultats et les propositions de création de classes concernent le LMD.',
                'mixte' => 'Les raccourcis de résultats et les créations de classes couvrent les deux systèmes.',
                default => 'Les raccourcis habituels et les propositions de l’assistant sont conservés.',
            } }}</dd>
        </dl>
        <p class="mb-0">Les droits, les montants et les archives restent inchangés. Les dossiers antérieurs restent accessibles par la recherche ou leurs liens habituels.</p>
    </div>
    <div class="ac-actions">
        @if($token)
            <form method="post" action="{{ route($routeBase.'confirm') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <button type="submit" class="btn-acasi primary">Appliquer « {{ $labels[$target] }} »</button>
            </form>
        @elseif($issues)
            <form method="post" action="{{ route($routeBase.'preview') }}">
                @csrf
                <input type="hidden" name="mode" value="{{ $target }}">
                <button type="submit" class="btn-acasi primary">Vérifier à nouveau</button>
            </form>
        @endif
        <form method="post" action="{{ route($routeBase.'cancel') }}">
            @csrf
            <button type="submit" class="btn-acasi secondary">{{ $token ? 'Annuler' : 'Retour au choix' }}</button>
        </form>
    </div>
@endif
