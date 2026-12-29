@if($departements->isNotEmpty())
    <div>
        <span class="juy-label">Département</span>
        <x-au-select name="departement_id" label="Département" placeholder="Tous les départements"
            icon="fa-sitemap" :value="request()->integer('departement_id')"
            :options="$departements->pluck('nom', 'id')" :searchable="$departements->count() > 8" />
    </div>
@endif
<div>
    <span class="juy-label">@rang('parcours')</span>
    <x-au-select name="parcours_id" label="Parcours" placeholder="Tous les parcours" icon="fa-route"
        :value="request()->integer('parcours_id')" :searchable="$parcours->count() > 8" :options="$parcours->pluck('name', 'id')" />
</div>
<div class="{{ $creation ? 'juy-large' : '' }}">
    <span class="juy-label">Classe</span>
    <x-au-select name="classe_id" label="Classe" placeholder="{{ $creation ? 'Choisir une classe' : 'Toutes les classes' }}"
        icon="fa-chalkboard" :value="request()->integer('classe_id')" :searchable="$classes->count() > 8" :options="$classes->pluck('name', 'id')" />
    <small class="juy-info" aria-live="polite" data-juy-info></small>
</div>
