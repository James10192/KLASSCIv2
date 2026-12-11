@php
    $totalMail = (int) $courriels->sum();
    $livres = (int) ($courriels['delivered'] ?? 0);
    $soumis = (int) ($courriels['submitted'] ?? 0);
    $enAttente = (int) ($courriels['pending'] ?? 0) + (int) ($courriels['processing'] ?? 0) + (int) ($courriels['retrying'] ?? 0);
    $enConfirmation = (int) ($courriels['awaiting_dispatch'] ?? 0);
    $retardes = (int) ($courriels['delayed'] ?? 0);
    $echoues = (int) ($courriels['failed'] ?? 0);
@endphp
<div data-aps-summary data-total="{{ $totalMail }}">
<div class="aps-stats" style="grid-template-columns:repeat(auto-fit,minmax(125px,1fr));">
    <div class="aps-stat"><div class="aps-stat-value">{{ $totalMail }}</div><div class="aps-stat-label">Adresses retenues</div></div>
    <div class="aps-stat"><div class="aps-stat-value">{{ $enAttente }}</div><div class="aps-stat-label">En file / tentatives</div></div>
    <div class="aps-stat"><div class="aps-stat-value">{{ $soumis }}</div><div class="aps-stat-label">Acceptés, non confirmés</div></div>
    <div class="aps-stat"><div class="aps-stat-value">{{ $enConfirmation }}</div><div class="aps-stat-label">MailPulse à confirmer</div></div>
    <div class="aps-stat"><div class="aps-stat-value">{{ $livres }}</div><div class="aps-stat-label">Livraisons confirmées</div></div>
    <div class="aps-stat"><div class="aps-stat-value">{{ $retardes }}</div><div class="aps-stat-label">Livraisons retardées</div></div>
    <div class="aps-stat"><div class="aps-stat-value">{{ $echoues }}</div><div class="aps-stat-label">Échecs connus</div></div>
</div>
<div class="mt-3" role="status" aria-live="polite">
    @php
        $campagneLibelle = match($etatCampagneCourriels['status']) {
            'complete_delivered' => 'Diffusion terminée : toutes les adresses ont été délivrées.',
            'complete_with_failures' => 'Diffusion terminée avec des échecs à analyser.',
            'no_recipients' => 'Aucune adresse enregistrée pour cette annonce.',
            default => 'Diffusion en cours : aucune relance des messages soumis ou retardés.',
        };
    @endphp
    <div class="d-flex justify-content-between gap-2 flex-wrap align-items-center">
        <strong>{{ $campagneLibelle }}</strong>
        <span class="text-muted small">{{ $etatCampagneCourriels['delivered'] }} / {{ $etatCampagneCourriels['total'] }} délivrés</span>
    </div>
    @if($etatCampagneCourriels['total'] > 0)
        <progress class="w-100 mt-2" max="{{ $etatCampagneCourriels['total'] }}" value="{{ $etatCampagneCourriels['delivered'] }}"
            aria-label="Courriels délivrés sur les adresses enregistrées">
            {{ $etatCampagneCourriels['percent'] }} %
        </progress>
    @endif
    @if($etatCampagneCourriels['status'] === 'complete_delivered')
        <p class="small text-muted mb-0">Toutes les adresses sont confirmées. Aucun nouveau traitement de cette diffusion n'est nécessaire.</p>
    @elseif($etatCampagneCourriels['status'] === 'complete_with_failures')
        <p class="small text-muted mb-0">Ne relancez pas les adresses rejetées sans analyser le code et rapprocher les événements MailPulse.</p>
    @endif
</div>
</div>
