<div class="m-kpi">
    <a x-bind:href="d.liensRapprochement.classes" class="m-kpi-link">
        <span class="v" x-text="mCompact(d.totalDue)">{{ $dmCompact((float) $totalDue) }}</span>
        <span class="l">Frais souscrits</span>
        <span class="d mute" x-text="'FCFA · ' + mPluriel(d.countDue, 'inscription')">FCFA · {{ $countDue }} inscription{{ $countDue > 1 ? 's' : '' }}</span>
    </a>
    <a x-bind:href="d.liensRapprochement.relances" class="m-kpi-link">
        <span class="v" x-text="mCompact(d.totalOverdue)">{{ $dmCompact((float) $totalOverdue) }}</span>
        <span class="l">Échu et reports antérieurs</span>
        <span class="d {{ $countOverdue > 0 ? 'bad' : 'ok' }}"
              x-bind:class="d.countOverdueActive > 0 ? 'bad' : 'ok'"
              x-text="'Reports · ' + mFmt(d.totalArrears) + ' FCFA'">{{ $countOverdue }} étudiant{{ $countOverdue > 1 ? 's concernés' : ' concerné' }}</span>
    </a>
    <a x-bind:href="d.liensRapprochement.classes" class="m-kpi-link">
        <span class="v" x-text="mCompact(d.totalRemaining)">{{ $dmCompact((float) ($totalRemaining ?? 0)) }}</span>
        <span class="l">Reste annuel</span>
        <span class="d mute" x-text="'Échu année · ' + mFmt(d.totalOverdueYear) + ' FCFA'"></span>
    </a>
    <a x-bind:href="d.liensRapprochement.classes" class="m-kpi-link">
        <span class="v" x-text="mCompact(d.totalStudentPaid)">{{ $dmCompact((float) ($totalStudentPaid ?? 0)) }}</span>
        <span class="l">Net validé de l’année</span>
        <span class="d mute" x-text="'Imputé · ' + mFmt(d.totalApplied) + ' FCFA'"></span>
    </a>
    <a x-bind:href="d.liensRapprochement.classes" class="m-kpi-link">
        <span class="v" x-text="mCompact(d.totalUnallocated)">{{ $dmCompact((float) ($totalUnallocated ?? 0)) }}</span>
        <span class="l">À ventiler</span>
        <span class="d mute" x-text="'Dont crédits · ' + mFmt(d.totalCredit) + ' FCFA'"></span>
    </a>
    <a @if($dmHrefAValider) href="{{ $dmHrefAValider }}" @endif class="m-kpi-link">
        <span class="v" x-text="mFmt(d.countToValidate)">{{ (int) ($countToValidate ?? 0) }}</span>
        <span class="l">À valider</span>
        <span class="d {{ ($countToValidate ?? 0) > 0 ? 'warn' : 'ok' }}"
              x-bind:class="d.countToValidate > 0 ? 'warn' : 'ok'"
              x-text="d.countToValidate > 0 ? 'En attente de validation' : 'Tout est validé'">{{ ($countToValidate ?? 0) > 0 ? 'En attente de validation' : 'Tout est validé' }}</span>
    </a>
    <a @if($dmHrefValides) href="{{ $dmHrefValides }}" @endif class="m-kpi-link">
        <span class="v" x-text="mFmt(d.countValidatedToday)">{{ (int) ($countValidatedToday ?? 0) }}</span>
        <span class="l">Validés aujourd'hui</span>
        <span class="d ok" x-text="mFmt(d.totalValidatedToday) + ' FCFA'">{{ number_format((float) ($totalValidatedToday ?? 0), 0, ',', ' ') }} FCFA</span>
    </a>
