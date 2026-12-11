<div class="table-responsive">
    <table id="aps-email-table" class="aps-deliveries-table table align-middle">
        <thead><tr>
            <th scope="col">Destinataire</th>
            <th scope="col">État</th>
            <th scope="col">Tentatives</th>
            <th scope="col">Dernière mise à jour</th>
            <th scope="col">Motif / code</th>
        </tr></thead>
        <tbody>
        @forelse($destinataires as $livraison)
            @php
                $etatTexte = match($livraison->status) {
                    'delivered' => 'Délivré', 'delayed' => 'Retardé',
                    'submitted' => 'Soumis', 'failed' => 'Échec',
                    'retrying' => 'Nouvelle tentative', 'processing' => 'En cours',
                    'awaiting_dispatch' => 'À confirmer', default => 'En attente'
                };
                $couleur = match($livraison->status) {
                    'delivered' => 'success', 'failed' => 'danger',
                    'delayed', 'retrying' => 'warning', default => 'secondary'
                };
            @endphp
            <tr data-livraison-id="{{ $livraison->id }}">
                <td class="aps-deliveries-email">{{ $livraison->email }}</td>
                <td><span class="aps-delivery-status aps-delivery-status--{{ $couleur }}">{{ $etatTexte }}</span></td>
                <td>{{ (int) $livraison->attempts }}</td>
                <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($livraison->updated_at)->format('d/m/Y H:i') }}</td>
                <td class="aps-deliveries-code">
                    <small>{{ $livraison->error_code === 'local_rate_limit' ? 'Quota local temporaire' : ($livraison->error_code ?: '—') }}</small>
                    @if($relanceOperateur ?? false)
                        <button type="button" class="aps-retry-action mt-2" data-aps-history
                            aria-haspopup="dialog" aria-label="Historique de {{ $livraison->email }}"
                            data-email="{{ $livraison->email }}"
                            data-history="{{ route('esbtp.annonces.courriels.historique', [$annonce, $livraison->id]) }}"
                            data-events="{{ route('esbtp.annonces.courriels.evenements', [$annonce, $livraison->id, 'ATTEMPT']) }}">
                            <i class="fas fa-history" aria-hidden="true"></i> Historique
                        </button>
                    @endif
                    @if(($relanceOperateur ?? false) && $livraison->status === 'failed')
                        <button type="button" class="aps-retry-action mt-2" data-aps-retry
                            aria-haspopup="dialog" aria-label="Diagnostiquer {{ $livraison->email }}"
                            data-email="{{ $livraison->email }}"
                            data-diagnostic="{{ route('esbtp.annonces.courriels.diagnostic-relance', [$annonce, $livraison->id]) }}"
                            data-relance="{{ route('esbtp.annonces.courriels.relance', [$annonce, $livraison->id]) }}">
                            <i class="fas fa-search" aria-hidden="true"></i> Diagnostiquer
                        </button>
                    @endif
                    @if(($relanceLot ?? false) && ($relanceOperateur ?? false) && $livraison->status === 'failed')
                        <label class="d-block small mt-2">
                            <input type="checkbox" class="form-check-input me-1" data-aps-retry-pick
                                data-id="{{ $livraison->id }}" data-email="{{ $livraison->email }}"
                                aria-label="Sélectionner {{ $livraison->email }} pour la relance groupée">
                            Sélectionner
                        </label>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-muted py-3 text-center">
                Aucune adresse pour ce filtre. Vérifiez le traitement de la file.
            </td></tr>
        @endforelse
        </tbody>
    </table>
</div>
{{-- Le paginateur sert UNIQUEMENT de métadonnée aux fetch AJAX.
     Aucun numéro de page visible si JavaScript fonctionne. --}}
<div id="aps-email-pages" hidden style="display:none!important" aria-hidden="true">{{ $destinataires->links() }}</div>
<noscript><nav class="aps-email-pagination-fallback" aria-label="Pages des destinataires">{{ $destinataires->links() }}</nav></noscript>
<div class="d-flex justify-content-center mt-2">
    <button type="button" id="aps-email-more" class="btn btn-outline-primary btn-sm" hidden>Charger plus de destinataires</button>
</div>
<p id="aps-email-ajax-status" class="small text-muted mt-2" role="status" aria-live="polite"></p>

@if(request()->ajax() && isset($courriels, $etatCampagneCourriels))
    <div hidden aria-hidden="true">@include('esbtp.annonces._courriels-compteurs')</div>
@endif
