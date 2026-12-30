<table class="jc-pdf-table">
    <thead>
        <tr>
            <th style="width:9%;">Date</th>
            <th style="width:11%;">N&deg; Re&ccedil;u</th>
            <th style="width:16%;">&Eacute;tudiant</th>
            <th style="width:12%;">Cat&eacute;gorie</th>
            <th style="width:10%;">Mode</th>
            <th style="width:11%; text-align:right;">Montant</th>
            <th style="width:12%;">Encaiss&eacute; par</th>
            <th style="width:12%;">Valid&eacute; par</th>
            <th style="width:7%;">Statut</th>
        </tr>
    </thead>
    <tbody>
        @foreach($paiements as $p)
            <tr>
                <td style="white-space:nowrap;">{{ optional($p->date_paiement)->format('d/m/Y') ?? '-' }}</td>
                <td class="num">{{ ($p->isAvoir() ? $p->numero_avoir : $p->numero_recu) ?: '#'.$p->id }}</td>
                <td>
                    @if($p->inscription && $p->inscription->etudiant)
                        {{ trim(($p->inscription->etudiant->prenoms ?? '') . ' ' . ($p->inscription->etudiant->nom ?? '')) }}<br>
                        <span class="meta">{{ $p->inscription->etudiant->matricule ?? '' }}{{ $p->inscription->classe ? ' - ' . $p->inscription->classe->name : '' }}</span>
                    @else
                        -
                    @endif
                </td>
                <td>{{ $p->fraisCategory->name ?? $p->motif ?? '-' }}</td>
                <td>{{ \App\Enums\ModePaiement::libelleJournal($p->mode_paiement) ?? '-' }}</td>
                <td class="amount {{ in_array($p->status, ['rejete', html_entity_decode('rejet&eacute;')], true) ? 'amount-rejected' : ($p->status === 'en_attente' ? 'amount-pending' : '') }}">
                    {{ number_format($p->isAvoir() ? -(float) $p->montant : (float) $p->montant, 0, ',', ' ') }} F
                </td>
                <td>{{ $p->createdBy->name ?? '-' }}</td>
                <td>
                    @if($p->validatedBy)
                        {{ $p->validatedBy->name }}<br>
                        <span class="meta">{{ $p->dateValidationLisible('d/m/Y H:i') }}</span>
                    @else
                        -
                    @endif
                </td>
                <td>{{ \Illuminate\Support\Str::ucfirst(str_replace('_', ' ', $p->status)) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
