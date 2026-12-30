@php
    $categoryName = $categoryName ?? null;
    if ($categoryName === null) {
        if ($paiement->fraisCategory) {
            $categoryName = $paiement->fraisCategory->name;
        } elseif ($paiement->categorie) {
            $categoryName = $paiement->categorie->nom ?? null;
        }
    }

    // Un versement peut couvrir PLUSIEURS frais. N'imprimer que la categorie
    // designee au guichet fait mentir le recu des que la somme a ete repartie :
    // l'etudiant lit « Scolarite » sur un papier qui a aussi paye sa ramette.
    $recuVentilation = $recuVentilation ?? $paiement->ventilation();

    // Un seul frais servi peut aussi différer du frais désigné, déjà soldé.
    if ($recuVentilation->count() === 1) {
        $categoryName = $recuVentilation->first()['nom'] ?? $categoryName;
    } elseif ($recuVentilation->count() > 1) {
        $categoryName = $recuVentilation
            ->map(fn ($part) => $part['nom'].' : '.number_format($part['montant'], 0, ',', ' '))
            ->implode(' · ');
    }
@endphp

<div class="header-section" id="receipt-header-{{ $copyIndex }}">
    @include('esbtp.paiements.recu.'.$template.'.entete')
</div>
<div class="receipt-air"></div>

<table class="copy-bar" width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr>
        <td class="copy-tag">{{ $copyTag }}</td>
        <td class="copy-num">
            Reçu N°
            <span class="copy-num-val">{{ $paiement->numero_recu }}</span>
        </td>
    </tr>
</table>
<div class="receipt-air"></div>

@include('esbtp.paiements.recu.'.$template.'.identite')
<div class="receipt-air"></div>

@include('esbtp.paiements.recu.'.$template.'.montant')
<div class="receipt-air"></div>

@php
    $fraisLignes = collect($fraisLignes ?? []);
    $resteAPayer = (float) ($resteAPayer ?? 0);
@endphp
@if($fraisLignes->isNotEmpty())
<table class="fees" width="100%" border="0" cellspacing="0" cellpadding="0">
    @foreach ($fraisLignes->chunk((int) $print['fee_columns']) as $row)
    <tr>
        @foreach ($row as $ligne)
        <td>
            <span class="chk {{ $ligne['checked'] ? '' : 'chk-off' }}">{{ $ligne['checked'] ? '[X]' : '[ ]' }}</span>
            <span class="{{ !empty($ligne['current']) ? 'fee-now' : '' }}">{{ $ligne['name'] }}</span>
            @if(!empty($ligne['in_kind']))
                <span class="fee-note">reçu en nature</span>
            @elseif(($ligne['restant'] ?? 0) > 0)
                <span class="fee-note">{{ number_format($ligne['restant'], 0, ',', ' ') }}</span>
            @elseif(!empty($ligne['non_configure']))
                <span class="fee-note">exempté</span>
            @endif
        </td>
        @endforeach
        @for ($i = $row->count(); $i < (int) $print['fee_columns']; $i++)
        <td></td>
        @endfor
    </tr>
    @endforeach
</table>
@endif
<table class="reste" width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr>
        <td class="reste-lbl">Déjà versé · net validé année</td>
        <td class="reste-val">{{ number_format((float) ($totalVerse ?? 0), 0, ',', ' ') }} FCFA</td>
        <td class="reste-lbl">Reste dossier</td>
        <td class="reste-val rf-balance">{{ number_format($resteAPayer, 0, ',', ' ') }} FCFA</td>
    </tr>
    @if(($creditAnnee ?? 0) > 0 || ($autresAnnees ?? 0) > 0 || ($attenteAnnee ?? 0) > 0 || ($aVentiler ?? 0) > 0)
        <tr><td colspan="4" class="fee-note">
            @if(($autresAnnees ?? 0) > 0) Dont arriérés : {{ number_format($autresAnnees, 0, ',', ' ') }} F. @endif
            @if(($attenteAnnee ?? 0) > 0) En attente sur l’année : {{ number_format($attenteAnnee, 0, ',', ' ') }} F. @endif
            @if(($creditAnnee ?? 0) > 0) Crédit annuel : {{ number_format($creditAnnee, 0, ',', ' ') }} F. @endif
            @if(($aVentiler ?? 0) > 0) À ventiler, crédit inclus : {{ number_format($aVentiler, 0, ',', ' ') }} F. @endif
        </td></tr>
    @endif
</table>

    @php
        $versementsAvant = collect($versementsAvant ?? [])->take(-2)->values();
        $versementsApres = collect($versementsApres ?? [])->take(2)->values();
    @endphp
    @if($versementsAvant->isNotEmpty() || $versementsApres->isNotEmpty())
    <table class="vers" width="100%" border="0" cellspacing="0" cellpadding="0">
        <tr>
            <td>
                <div class="vers-lbl">Versements antérieurs</div>
                @forelse ($versementsAvant as $v)
                    <div class="vers-ligne">{{ optional($v->date_paiement)->format('d/m/Y') }} · {{ number_format((float) $v->montant, 0, ',', ' ') }} FCFA · {{ $v->numero_recu }}</div>
                @empty
                    <div class="vers-ligne">—</div>
                @endforelse
            </td>
            <td>
                <div class="vers-lbl">Versements postérieurs</div>
                @forelse ($versementsApres as $v)
                    <div class="vers-ligne">{{ optional($v->date_paiement)->format('d/m/Y') }} · {{ number_format((float) $v->montant, 0, ',', ' ') }} FCFA · {{ $v->numero_recu }}</div>
                @empty
                    <div class="vers-ligne">—</div>
                @endforelse
            </td>
        </tr>
    </table>
    @endif

    @if($paiement->creator)
<table class="encaissed" width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr>
        <td class="encaissed-lbl">Encaissé par</td>
        <td class="encaissed-val">{{ $paiement->encaisseur_recu }}</td>
    </tr>
</table>
@endif

<div class="receipt-air"></div>
<table class="signs" width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr>
        <td>
            <div class="sign-title">{{ $paiement->date_validation ? 'Validation' : 'Saisie' }}</div>
            <div class="sign-line">{{ $paiement->date_validation ? $paiement->dateValidationLisible() : ($paiement->created_at?->format('d/m/Y à H:i') ?? '—') }}</div>
        </td>
        <td>
            <div class="sign-title">Signature et Cachet</div>
            {{-- Signataire = celui qui a GENERE le recu, donc celui qui a encaisse.
                 Le validateur signait auparavant un document qu'il n'avait pas
                 emis : le cachet engage la personne qui a recu l'argent et remis
                 le papier, pas celle qui a coche la validation ensuite — souvent
                 un autre poste, parfois un autre jour. C'est aussi le nom deja
                 imprime sur « Encaisse par ». --}}
            <div class="sign-line">{{ $paiement->encaisseur_recu }}</div>
        </td>
    </tr>
</table>

<div class="receipt-air"></div>
<div class="footer-section" id="receipt-footer-{{ $copyIndex }}">
    <div class="footer-warning">Ce reçu est un document officiel. Toute falsification constitue un délit passible de poursuites judiciaires.</div>
    <div class="footer-contact">{{ $settings['school_name'] ?? 'KLASSCI' }} — {{ $settings['school_address'] ?? '' }}@if(!empty($settings['school_phone'])) — Tél: {{ $settings['school_phone'] }}@endif</div>
</div>
