@php
    $brouillon = json_decode($state->academic_draft ?? 'null', true) ?: [];
    $valeur = static fn (string $champ) => old($champ, $brouillon[$champ] ?? '');
    $branche = $mode === 'mixte' ? request('branche', $valeur('branche')) : $mode;
    $apercu = ($demo ?? false) ? null : session('apercu_academique');
@endphp
@if ($mode === 'mixte')
    <h1>Quelle formation souhaitez-vous ouvrir ?</h1>
    <p>Une classe suffit pour commencer. L’année sera commune aux deux formations.</p>
    <nav class="ob-actions mb-4" aria-label="Formation à configurer">
        @foreach (['bts', 'lmd'] as $choix)
            <a class="{{ $branche === $choix ? 'ob-primary' : 'ob-secondary' }}"
               href="{{ route(($demo ?? false) ? 'demo.index' : 'onboarding.index', ['step'=>'academique', 'branche'=>$choix]) }}"
               @if($branche === $choix) aria-current="page" @endif>
                {{ strtoupper($choix) }} · {{ ($branches[$choix] ?? null) ? 'Prêt' : 'À compléter' }}
            </a>
        @endforeach
    </nav>
@else
    <h1>Ouvrir une classe {{ strtoupper($mode) }}</h1>
@endif
@if (in_array($branche, ['bts','lmd'], true))
    @php
        if (($brouillon['branche'] ?? $branche) !== $branche) {
            $valeur = static fn (string $champ) => in_array($champ, ['annee','debut','fin'], true) ? ($brouillon[$champ] ?? '') : '';
        }
        $elements = $branche === 'bts'
            ? ['filiere' => ['Quelle est la filière ?', 'Filière', 'Bâtiment', 'BAT']]
            : ['domaine' => ['Quel est le domaine d’études ?', 'Domaine', 'Sciences et technologies', 'ST'],
               'mention' => ['Quelle est la mention ?', 'Mention', 'Informatique', 'INFO']];
    @endphp
    <div id="ob-academique">
        @if ($year ?? null)
            <p>Année courante <strong>{{ $year->display_name }}</strong></p>
        @endif
        <form method="post" action="{{ ($demo ?? false) ? route('demo.action', 'apercu') : route('onboarding.academique.apercu') }}" id="ob-structure" @if($apercu) hidden @endif>
            @csrf
            <input type="hidden" name="branche" value="{{ $branche }}">
            @unless ($year ?? null)
                <fieldset class="mb-3">
                    <legend>Quelle est l’année universitaire en cours ?</legend>
                    <label class="ob-field">Libellé de l’année
                        <input name="annee" maxlength="50" class="form-control" placeholder="Ex. 2026-2027" value="{{ $valeur('annee') }}" required>
                    </label>
                    <div class="ob-grid">
                        <label class="ob-field">Date de début
                            <input name="debut" type="date" class="form-control" value="{{ $valeur('debut') }}" required>
                        </label>
                        <label class="ob-field">Date de fin
                            <input name="fin" type="date" class="form-control" value="{{ $valeur('fin') }}" required>
                        </label>
                    </div>
                </fieldset>
            @endunless
            @foreach ($elements as $champ => [$question, $titre, $exemple, $code])
                <fieldset class="mb-3">
                    <legend>{{ $question }}</legend>
                    <div class="ob-grid">
                        <label class="ob-field">{{ $titre }}
                            <input name="{{ $champ }}" maxlength="255" class="form-control" value="{{ $valeur($champ) }}" placeholder="Ex. {{ $exemple }}" required>
                        </label>
                        <label class="ob-field">Code
                            <input name="code_{{ $champ }}" maxlength="50" class="form-control" value="{{ $valeur('code_'.$champ) }}" placeholder="Ex. {{ $code }}" required>
                        </label>
                    </div>
                    <p class="small mt-2">Si cette fiche existe, reprenez son nom et son code. Elle sera conservée.</p>
                </fieldset>
            @endforeach
            <fieldset class="mb-3">
                <legend>Quel niveau ouvrez-vous ?</legend>
                <label class="ob-field">Niveau d’études
                    <select name="niveau" class="form-select" required>
                        <option value="">Sélectionner un niveau</option>
                        @foreach (\App\Services\Onboarding\PremiereClasse::niveaux($branche) as $code => $definition)
                            <option value="{{ $code }}" @selected($valeur('niveau') === $code)>{{ $definition[2] }}</option>
                        @endforeach
                    </select>
                </label>
                @if ($branche === 'lmd')
                    <label class="ob-choice mt-3">
                        <input type="checkbox" name="specialisation" value="1" @checked($valeur('specialisation')) aria-controls="ob-parcours">
                        <span>Cette classe suit un parcours de spécialisation</span>
                    </label>
                    <p class="small">Pour un tronc commun à toute la mention, laissez cette case vide.</p>
                    <div class="ob-grid" id="ob-parcours">
                        <label class="ob-field">Parcours
                            <input name="parcours" maxlength="255" class="form-control" value="{{ $valeur('parcours') }}" placeholder="Ex. Génie logiciel">
                        </label>
                        <label class="ob-field">Code du parcours
                            <input name="code_parcours" maxlength="50" class="form-control" value="{{ $valeur('code_parcours') }}" placeholder="Ex. GL">
                        </label>
                    </div>
                @endif
            </fieldset>
            <fieldset class="mb-3">
                <legend>Comment s’appelle la classe ?</legend>
                <div class="ob-grid">
                    <label class="ob-field">Nom de la classe
                        <input name="classe" class="form-control" maxlength="255" value="{{ $valeur('classe') }}" placeholder="{{ $branche === 'bts' ? 'Ex. Bâtiment 1A' : 'Ex. Informatique L1' }}" required>
                    </label>
                    <label class="ob-field">Code de la classe
                        <input name="code_classe" class="form-control" maxlength="50" value="{{ $valeur('code_classe') }}" placeholder="{{ $branche === 'bts' ? 'Ex. BAT-1A' : 'Ex. INFO-L1' }}" required>
                    </label>
                </div>
                <label class="ob-field">Nombre de places
                    <input name="places" class="form-control" type="number" min="1" max="2147483647" value="{{ $valeur('places') }}" required>
                </label>
            </fieldset>
            <div id="ob-erreur" role="alert" hidden class="alert alert-danger"></div>
            <div class="ob-actions">
                <button type="button" class="ob-secondary" data-back hidden>Retour</button>
                <button type="button" class="ob-primary" data-next hidden>Continuer</button>
                <button class="ob-primary" data-preview>Vérifier le récapitulatif</button>
            </div>
            <div class="ob-actions mt-3">
                <button class="ob-secondary" formaction="{{ ($demo ?? false) ? route('demo.action', 'brouillon') : route('onboarding.academique.brouillon') }}" formnovalidate>Enregistrer le brouillon</button>
                <button class="ob-secondary" formaction="{{ ($demo ?? false) ? route('demo.action', 'brouillon') : route('onboarding.academique.brouillon') }}" name="quitter" value="1" formnovalidate>Enregistrer et quitter</button>
            </div>
        </form>
        <div data-review aria-live="polite">
            @if($apercu)
                @include('onboarding.recapitulatif-academique', $apercu)
            @endif
        </div>
    </div>
    @push('scripts')
        <script src="{{ asset('js/onboarding-academique.js') }}?v={{ @filemtime(public_path('js/onboarding-academique.js')) ?: '1' }}" defer></script>
    @endpush
@endif
