<table class="meta" width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr>
        <td>
            <div class="lbl">Matricule</div>
            <div class="val mono rf-matricule">{{ $paiement->etudiant->matricule }}</div>
        </td>
        <td>
            <div class="lbl">Nom et Prénoms</div>
            <div class="val rf-student">{{ $paiement->etudiant?->nom_complet ?: $paiement->etudiant?->user?->name ?? 'N/A' }}</div>
        </td>
        <td>
            <div class="lbl">Filière</div>
            <div class="val rf-filiere">{{ $paiement->inscription->filiere->name ?? 'N/A' }}</div>
        </td>
        <td>
            <div class="lbl">Niveau</div>
            <div class="val rf-niveau">{{ $paiement->inscription->niveauEtude->name ?? 'N/A' }}</div>
        </td>
    </tr>
    <tr>
        <td>
            <div class="lbl">Date de paiement</div>
            <div class="val rf-date">{{ $paiement->date_paiement->format('d/m/Y') }}</div>
            @if($paiement->created_at)
                <div class="fee-note rf-timestamp">Saisi le {{ $paiement->created_at->format('d/m/Y à H:i') }}</div>
            @endif
            @if($paiement->date_validation)
                <div class="fee-note rf-timestamp">Validé le {{ $paiement->dateValidationLisible() }}</div>
            @endif
        </td>
        <td>
            <div class="lbl">Statut d'affectation</div>
            <div class="val rf-affectation">{{ $affectationLabel ?? $paiement->inscription?->affectationStatusLabel() ?? '—' }}</div>
        </td>
        <td>
            <div class="lbl">Mode de paiement</div>
            <div class="val rf-mode">{{ $paiement->libelleModeDocument() }}</div>
        </td>
        <td>
            <div class="lbl">Statut</div>
            <div class="val rf-status">
                <span class="badge badge-{{ $paiement->status === 'validé' ? 'success' : ($paiement->status === 'en_attente' ? 'warning' : 'danger') }}">{{ $paiement->status_formatte }}</span>
            </div>
        </td>
    </tr>
    {{-- Un versement réparti sur plusieurs frais prend toute la largeur : dans une
         seule case, huit frais feraient refuser le reçu. --}}
    @php $ventile = $recuVentilation->count() > 1; @endphp
    @if($ventile)
    <tr>
        <td colspan="4" style="width: 100%;">
            <span class="lbl">Catégorie de frais : </span>
            <span class="val rf-category">{{ $categoryName }}</span>
        </td>
    </tr>
    @endif
    @if($categoryName || $paiement->fraisCategory?->accepts_in_kind || $paiement->tranche || $paiement->reference_paiement || $paiement->ventilation_rectifiee_le)
    <tr>
        <td>
            <div class="lbl">Catégorie de frais</div>
            <div class="val rf-category">{{ $ventile ? 'Voir ci-dessus' : ($categoryName ?? '—') }}</div>
            @if($paiement->ventilation_rectifiee_le)
                <div class="rf-fee_note" style="color: #92400e;">
                    Ventilation rectifiée le {{ $paiement->ventilation_rectifiee_le->format('d/m/Y') }}
                    — montant et numéro de reçu inchangés.
                </div>
            @endif
        </td>
        <td>
            <div class="lbl">Règlement</div>
            <div class="val rf-reglement">{{ $paiement->fraisCategory?->accepts_in_kind ? 'Équivalent en frais (fourniture non déposée)' : '—' }}</div>
        </td>
        <td>
            <div class="lbl">Tranche</div>
            <div class="val rf-tranche">{{ $paiement->tranche ?: '—' }}</div>
        </td>
        <td>
            <div class="lbl">Référence</div>
            <div class="val mono rf-reference">{{ $paiement->reference_paiement ?: '—' }}</div>
        </td>
    </tr>
    @endif
</table>
