@props(['value' => null, 'nom' => null])
{{-- Organisme financeur d'une prise en charge. A poser dans le meme formulaire
     que le champ de mode : il apparait quand « Prise en charge » est choisi.
     `value` et `nom` gardent l'organisme d'un versement existant, meme archive.
     Les attributs supplementaires vont au champ natif. --}}
@if(auth()->check() && app(\App\Services\MobileMoneyPaymentGuard::class)->allowsMode(auth()->user(), 'prise_en_charge'))
<div class="fin-picker" data-financeur-picker data-url="{{ route('esbtp.paiements.financeurs.options') }}"
     data-selected="{{ is_scalar($value) ? $value : '' }}" data-nom="{{ $nom }}" hidden>
    <span class="fin-picker-label">Organisme financeur <span class="text-danger">*</span></span>
    <input type="search" class="form-control" data-financeur-search hidden maxlength="120" autocomplete="off"
           aria-label="Rechercher un organisme financeur" placeholder="Rechercher par nom ou code">
    <x-au-select {{ $attributes }} name="organisme_financeur_id" class="fin-picker-select" :options="[]"
        label="Organisme financeur" placeholder="Sélectionner un organisme" icon="fa-building" searchable />
    <small data-financeur-status role="status" aria-live="polite"></small>
    @error('organisme_financeur_id')<small class="text-danger">{{ $message }}</small>@enderror
</div>
@endif
@once
@push('styles')
<style>
.fin-picker{display:flex;flex-direction:column;gap:.35rem;margin:.75rem 0;scroll-margin:130px}
.fin-picker[hidden],.fin-picker [hidden]{display:none!important}
.fin-picker-label{font-size:.85rem;font-weight:600;color:#1e293b}
.fin-picker .fin-picker-select{display:flex!important;width:100%}
.fin-picker .fin-picker-select .au-select-trigger{width:100%;min-height:44px}
.fin-picker small{color:#64748b;font-size:.75rem}
.fin-picker small:empty{display:none}
</style>
@endpush
@push('scripts')
<script src="{{ asset('js/paiements/financeur-picker.js') }}?v={{ @filemtime(public_path('js/paiements/financeur-picker.js')) ?: '1' }}" defer></script>
@endpush
@endonce
