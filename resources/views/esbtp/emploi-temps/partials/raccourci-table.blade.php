@if(!empty($timetableShortcut) && ($timetableShortcut['show'] ?? false))
    <div class="table-shortcut-row p-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <strong><i class="fas fa-calendar-exclamation me-2"></i>Raccourci emplois du temps</strong>
            <div class="text-muted small">
                @if($timetableShortcut['missing'] > 0)
                    {{ $timetableShortcut['missing'] }} classe(s) sans emploi du temps
                @endif
                @if($timetableShortcut['expired'] > 0)
                    {{ $timetableShortcut['missing'] > 0 ? ' • ' : '' }}{{ $timetableShortcut['expired'] }} expiré(s)
                @endif
                @if($timetableShortcut['expiring_soon'] > 0)
                    {{ ($timetableShortcut['missing'] > 0 || $timetableShortcut['expired'] > 0) ? ' • ' : '' }}{{ $timetableShortcut['expiring_soon'] }} expire(nt) bientôt
                @endif
            </div>
            <button type="button" class="btn btn-link btn-sm p-0 mt-1" data-bs-toggle="modal" data-bs-target="#quickGenerateHelpModal">
                <i class="fas fa-info-circle me-1"></i>Voir le fonctionnement
            </button>
        </div>
        @if(auth()->user()->hasAnyPermission(['admin.access', 'identity.school_manager']) || auth()->user()->can('timetables.create'))
            <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#quickGenerateModal">
                <i class="fas fa-bolt me-1"></i>Créer maintenant
            </button>
        @endif
    </div>
@endif
