@php
    $decisionsData = $jury->decisions->map(fn ($d) => \App\Services\LMD\JuryDecisionPresentation::ligne($d))->values();

    $membresData = $jury->membres->map(function ($m) use ($jury) {
        return [
            'id' => $m->id,
            'user_id' => $m->user_id,
            'user_name' => $m->user?->name ?: 'Utilisateur #' . $m->user_id,
            'role' => $m->role,
            'present' => (bool) $m->present,
            'has_signed' => $m->hasSigned(),
            'can_sign' => $m->canBeSignedBy((int) auth()->id()) && !$m->hasSigned() && !$jury->isLocked(),
        ];
    })->values();
@endphp

@include('esbtp.lmd.jurys.partials.jury-scripts')
