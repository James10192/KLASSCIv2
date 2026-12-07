<div data-financeur-picker data-url="{{ route('esbtp.paiements.financeurs.options') }}"
     data-selected="{{ $pickerMobile ? '' : (is_scalar(old('organisme_financeur_id')) ? old('organisme_financeur_id') : '') }}">
    <label for="{{ $pickerId }}-search">Rechercher un organisme financeur</label>
    <input id="{{ $pickerId }}-search" type="search" class="form-control" data-financeur-search
           maxlength="120" autocomplete="off" placeholder="Nom ou code de l’organisme">
    <label for="{{ $pickerId }}">Organisme financeur</label>
    @if($pickerMobile)
        <x-au-select :id="$pickerId" :options="[]" placeholder="Sélectionner un organisme"
            icon="fa-building" x-on:change="form.financeur = $event.target.value; erreurs.organisme_financeur_id = ''" />
    @else
        <x-au-select :id="$pickerId" name="organisme_financeur_id" :options="[]" placeholder="Sélectionner un organisme"
            icon="fa-building" disabled />
    @endif
    <small data-financeur-status role="status" aria-live="polite"></small>
</div>
