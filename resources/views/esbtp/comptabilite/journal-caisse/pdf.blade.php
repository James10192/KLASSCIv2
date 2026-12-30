@php
    $totalCount = $totals['count'];
    $totalAmount = $totals['total'];
    $pdfCfg = \App\Helpers\SettingsHelper::getPdfSettings();
    $jcAccent = $pdfCfg['primary_color'] ?? '#0453cb';
    $jcHeaderText = $pdfCfg['header_text_color'] ?? '#ffffff';
@endphp

<x-pdf-document
    title="Journal de caisse"
    :subtitle="html_entity_decode('Livre des recettes chronologique &mdash; conforme OHADA')"
    :filters="$appliedFilters"
    orientation="landscape"
    :mpdf="$mpdf">

    <style>
        .jc-pdf-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8pt;
            margin-top: 8px;
        }
        .jc-pdf-table th {
            background-color: {{ $jcAccent }} !important;
            color: {{ $jcHeaderText }} !important;
            padding: 5px 6px;
            text-align: left;
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            border: 1px solid {{ $jcAccent }};
        }
        .jc-pdf-table td {
            padding: 3px 4px;
            border-bottom: 1px solid #e2e8f0;
            color: #1e293b;
        }
        .jc-pdf-table tr:nth-child(even) td {
            background: #f8fafc;
        }
        .jc-pdf-table .num {
            font-weight: bold;
            color: {{ $jcAccent }} !important;
        }
        .jc-pdf-table .amount {
            font-weight: bold;
            text-align: right;
            white-space: nowrap;
        }
        .jc-pdf-table .amount-rejected {
            color: #b91c1c;
        }
        .jc-pdf-table .amount-pending {
            color: #b45309;
        }
        .jc-pdf-table .meta {
            color: #64748b;
            font-size: 7.5pt;
        }
        .jc-pdf-empty {
            text-align: center;
            padding: 30px 10px;
            color: #94a3b8;
            font-style: italic;
            font-size: 10pt;
        }
    </style>

    <table class="pdf-kpi-table">
        <tr>
            <td class="pdf-kpi-cell" style="width:25%; background-color: {{ $jcAccent }} !important; color: {{ $jcHeaderText }} !important;">
                <div class="pdf-kpi-label">Mouvements</div>
                <div class="pdf-kpi-value">{{ number_format($totalCount, 0, ',', ' ') }}</div>
                <div class="pdf-kpi-sub">{{ $totalCount > 1 ? 'Lignes du journal' : 'Ligne du journal' }}</div>
            </td>
            <td class="pdf-kpi-cell" style="width:25%; background-color: {{ $jcAccent }} !important; color: {{ $jcHeaderText }} !important;">
                <div class="pdf-kpi-label">Total net</div>
                <div class="pdf-kpi-value">{{ number_format($totalAmount, 0, ',', ' ') }}</div>
                <div class="pdf-kpi-sub">FCFA</div>
            </td>
            <td class="pdf-kpi-cell" style="width:25%; background-color: {{ $jcAccent }} !important; color: {{ $jcHeaderText }} !important;">
                <div class="pdf-kpi-label">Modes utilisés</div>
                <div class="pdf-kpi-value">{{ count($totals['by_mode']) }}</div>
                <div class="pdf-kpi-sub">{{ count($totals['by_mode']) > 1 ? 'Moyens de paiement' : 'Moyen de paiement' }}</div>
            </td>
            <td class="pdf-kpi-cell" style="width:25%; background-color: {{ $jcAccent }} !important; color: {{ $jcHeaderText }} !important;">
                <div class="pdf-kpi-label">P&eacute;riode</div>
                <div class="pdf-kpi-value" style="font-size:10pt;">{{ $dateDebut->format('d/m') }} - {{ $dateFin->format('d/m') }}</div>
                <div class="pdf-kpi-sub">{{ $dateDebut->year === $dateFin->year ? $dateFin->year : $dateDebut->year.' – '.$dateFin->year }}</div>
            </td>
        </tr>
    </table>

    @if(!empty($totals['by_mode']))
        <table class="pdf-detail-table">
            <thead>
                <tr>
                    <th>Mode de paiement</th>
                    <th style="width:20%; text-align:right;">Lignes</th>
                    <th style="width:26%; text-align:right;">Montant</th>
                </tr>
            </thead>
            <tbody>
                @foreach($totals['by_mode'] as $mode => $stat)
                    <tr>
                        <td>{{ \App\Enums\ModePaiement::libelleJournal($mode) ?? html_entity_decode('Mode non renseign&eacute;') }}</td>
                        <td class="right">{{ number_format($stat['count'], 0, ',', ' ') }}</td>
                        <td class="right">{{ number_format($stat['total'], 0, ',', ' ') }} FCFA</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($totalCount === 0)
        <div class="jc-pdf-empty">
            Aucun paiement enregistr&eacute; pour cette p&eacute;riode ni ces crit&egrave;res.
        </div>
    @endif

</x-pdf-document>
