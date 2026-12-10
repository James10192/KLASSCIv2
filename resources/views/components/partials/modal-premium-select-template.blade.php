{{-- Gabarit unique : le composant AU fournit rendu et comportement. --}}
@once
<template id="km-premium-select-template">
    <x-au-select class="km-premium-select" label="Sélectionner" :searchable="true" :placeholder-is-first-option="false" />
</template>
@push('styles')
<link rel="stylesheet" href="{{ asset('css/modal-premium-select.css') }}?v={{ @filemtime(public_path('css/modal-premium-select.css')) ?: '1' }}">
@endpush
@push('scripts')
<script src="{{ asset('js/modal-premium-select.js') }}?v={{ @filemtime(public_path('js/modal-premium-select.js')) ?: '1' }}"></script>
@endpush
@endonce
