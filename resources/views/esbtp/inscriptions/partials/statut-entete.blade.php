<span class="is-hero-pill {{ $inscription->status === 'active' ? 'success' : ($inscription->status === 'en_attente' ? 'warning' : 'danger') }}">
    <i class="fas fa-{{ $inscription->status === 'active' ? 'check-circle' : ($inscription->status === 'en_attente' ? 'clock' : 'times-circle') }}"></i>
    {{ $inscription->status === 'active' ? 'Actif' : ucfirst(str_replace('_', ' ', $inscription->status)) }}
</span>
@if($inscription->workflow_step)
<span class="is-hero-pill">
    <i class="fas fa-tasks"></i> {{ $inscription->workflow_step_label ?? ucfirst(str_replace('_', ' ', $inscription->workflow_step)) }}
</span>
@endif
@if($inscription->is_sous_reserve)
<span class="is-hero-pill warning">
    <i class="fas fa-exclamation-triangle"></i> Sous réserve
</span>
@endif
