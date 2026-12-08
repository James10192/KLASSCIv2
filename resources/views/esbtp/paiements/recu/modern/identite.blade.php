<table class="meta" width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr>
        <td width="22%">
            <div class="lbl">Matricule</div>
            <div class="val mono rf-matricule">{{ $paiement->etudiant->matricule }}</div>
        </td>
        <td width="35%">
            <div class="lbl">Nom et Prénoms</div>
            <div class="val rf-student">{{ $paiement->etudiant?->nom_complet ?: $paiement->etudiant?->user?->name ?? 'N/A' }}</div>
        </td>
        <td width="25%">
            <div class="lbl">Filière</div>
            <div class="val rf-filiere">{{ $paiement->inscription->filiere->name ?? 'N/A' }}</div>
        </td>
        <td width="18%">
            <div class="lbl">Niveau</div>
            <div class="val rf-niveau">{{ $paiement->inscription->niveauEtude->name ?? 'N/A' }}</div>
        </td>
    </tr>
    <tr>
        <td>
            <div class="lbl">Date de paiement</div>
            <div class="val rf-date">{{ $paiement->date_paiement->format('d/m/Y') }}</div>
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
                <span class="badge badge-{{ $paiement->status === 'validé' ? 'success' : ($paiement->status === 'en_attente' ? 'warning' : 'danger') }}">
                    {{ $paiement->status_formatte }}
                </span>
            </div>
        </td>
    </tr>
    @if($paiement->created_at || $paiement->date_validation)
    <tr class="audit-row">
        <td colspan="4">
            {{-- La date métier n'a aucune heure (colonne DATE). L'heure vérifiable
                 de saisie vient de created_at, pas de date_paiement à 00:00. --}}
            @if($paiement->created_at)
                <span class="rf-timestamp">Saisi le {{ $paiement->created_at->format('d/m/Y à H:i') }}</span>
            @endif
            @if($paiement->created_at && $paiement->date_validation) &nbsp;·&nbsp; @endif
            @if($paiement->date_validation)
                <span class="rf-timestamp">Validé le {{ $paiement->dateValidationLisible() }}</span>
            @endif
        </td>
    </tr>
    @endif
    @if($categoryName || $paiement->fraisCategory?->accepts_in_kind || $paiement->tranche || $paiement->reference_paiement || $paiement->ventilation_rectifiee_le)
    <tr>
        <td colspan="4" class="fee-category">
            @if($categoryName)
                <span class="lbl">Catégorie de frais : </span>
                <span class="val rf-category">{{ $categoryName }}</span>
            @endif
            @if($paiement->ventilation_rectifiee_le)
                <div class="rf-fee_note" style="color: #92400e;">
                    Ventilation rectifiée le {{ $paiement->ventilation_rectifiee_le->format('d/m/Y') }}
                    — montant et numéro de reçu inchangés.
                </div>
            @endif
            @if($paiement->fraisCategory?->accepts_in_kind || $paiement->tranche || $paiement->reference_paiement)
                <div>
                    @if($paiement->fraisCategory?->accepts_in_kind)<span class="rf-reglement"><strong>Règlement :</strong> Équivalent en frais (fourniture non déposée)</span> @endif
                    @if($paiement->tranche)<span class="rf-tranche"><strong>Tranche :</strong> {{ $paiement->tranche }}</span> @endif
                    @if($paiement->reference_paiement)<span class="rf-reference"><strong>Référence :</strong> {{ $paiement->reference_paiement }}</span>@endif
                </div>
            @endif
        </td>
    </tr>
    @endif
</table>
