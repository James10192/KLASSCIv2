{{-- Une fenêtre par geste ; le contenu vient de la fiche portée par la carte. --}}
@canany(['organismes_financeurs.create', 'organismes_financeurs.edit'])
<dialog class="ofi-dialog" data-of-dialog="fiche" aria-labelledby="ofi-fiche-titre">
    <form method="POST" data-of-form data-creation="{{ route('esbtp.organismes-financeurs.store') }}" data-modification="{{ route('esbtp.organismes-financeurs.update', ['organisme' => 0]) }}">
        @csrf
        <header><h2 id="ofi-fiche-titre" data-of-titre></h2><button type="button" class="ofi-fermer" data-of-fermer aria-label="Fermer"><i class="fas fa-xmark" aria-hidden="true"></i></button></header>
        <div class="ofi-corps">
            <p class="ofi-erreur" data-of-erreur role="alert" hidden></p>
            <div class="ofi-grille">
                <div class="ofi-large"><label for="ofi-nom">Nom <span aria-hidden="true">*</span></label><input id="ofi-nom" name="nom" maxlength="180" autocomplete="off" required></div>
                <div><label for="ofi-categorie">Catégorie</label><input id="ofi-categorie" name="categorie" maxlength="120" placeholder="ONG, entreprise, mairie…"></div>
                <div><label for="ofi-code">Code <span aria-hidden="true">*</span></label><input id="ofi-code" name="code" maxlength="80" autocomplete="off" autocapitalize="none" required><small>Proposé d’après le nom, figé ensuite.</small></div>
            </div>
            <details class="ofi-plus" data-of-plus>
                <summary>Coordonnées et observations (facultatif)</summary>
                <div class="ofi-grille">
                    @foreach(['responsable' => ['Responsable', 'text'], 'telephone' => ['Téléphone', 'tel'], 'email' => ['E-mail', 'email'], 'adresse' => ['Adresse', 'text']] as $champ => [$label, $type])
                        <div><label for="ofi-{{ $champ }}">{{ $label }}</label><input id="ofi-{{ $champ }}" name="{{ $champ }}" type="{{ $type }}" maxlength="255" autocomplete="off"></div>
                    @endforeach
                    <div class="ofi-large"><label for="ofi-observations">Observations</label><textarea id="ofi-observations" name="observations" rows="2" maxlength="10000"></textarea></div>
                </div>
            </details>
        </div>
        <footer><button type="button" class="ofi-btn" data-of-fermer data-of-annuler>Annuler</button><button type="submit" class="ofi-btn ofi-btn--plein" data-of-valider></button></footer>
    </form>
</dialog>
@endcanany
@can('organismes_financeurs.archive')
<dialog class="ofi-dialog ofi-dialog--court" data-of-dialog="statut" aria-labelledby="ofi-statut-titre">
    <form method="POST" data-of-form data-modification="{{ route('esbtp.organismes-financeurs.statut', ['organisme' => 0]) }}">
        @csrf
        <input type="hidden" name="is_active">
        <header><h2 id="ofi-statut-titre" data-of-titre></h2><button type="button" class="ofi-fermer" data-of-fermer aria-label="Fermer"><i class="fas fa-xmark" aria-hidden="true"></i></button></header>
        <div class="ofi-corps"><p class="ofi-erreur" data-of-erreur role="alert" hidden></p><p class="mb-0" data-of-texte></p></div>
        <footer><button type="button" class="ofi-btn" data-of-fermer data-of-annuler>Annuler</button><button type="submit" class="ofi-btn ofi-btn--plein" autofocus data-of-valider></button></footer>
    </form>
</dialog>
@endcan
<dialog class="ofi-dialog ofi-dialog--court" data-of-dialog="voir" aria-labelledby="ofi-voir-titre">
    <header><h2 id="ofi-voir-titre" data-of-titre></h2><button type="button" class="ofi-fermer" data-of-fermer aria-label="Fermer"><i class="fas fa-xmark" aria-hidden="true"></i></button></header>
    <div class="ofi-corps"><dl class="ofi-fiche">
        @foreach(['code' => 'Code', 'categorie' => 'Catégorie', 'responsable' => 'Responsable', 'telephone' => 'Téléphone', 'email' => 'E-mail', 'adresse' => 'Adresse', 'observations' => 'Observations'] as $champ => $label)
            <dt>{{ $label }}</dt><dd data-of-champ="{{ $champ }}"></dd>
        @endforeach
    </dl></div>
</dialog>
