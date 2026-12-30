<x-pdf-document :title="$reportTitle" :subtitle="$reportSubtitle" :filters="$reportFilters" orientation="landscape">
    <style>
        .sfc-report { table-layout: fixed; font-size: 7.3pt; }
        .sfc-report thead { display: table-header-group; }
        .sfc-report tr { page-break-inside: avoid; }
        .sfc-report .money { text-align: right; white-space: nowrap; }
        .sfc-report .total td { font-weight: bold; background: #e8f0fc; }
        .sfc-report td { overflow-wrap: break-word; word-wrap: break-word; }
        .sfc-note { margin: 12px 0; color: #475569; font-size: 8pt; }
    </style>
    <table class="pdf-kpi-table" aria-label="Synthèse du rapport">
        <tr>
            <td class="pdf-kpi-cell"><div class="pdf-kpi-label">Attendu</div><div class="pdf-kpi-value">{{ number_format($rapport['totaux']['attendu'], 0, ',', ' ') }}</div></td>
            <td class="pdf-kpi-cell"><div class="pdf-kpi-label">Règlements imputés</div><div class="pdf-kpi-value">{{ number_format($rapport['totaux']['regle'], 0, ',', ' ') }}</div></td>
            <td class="pdf-kpi-cell"><div class="pdf-kpi-label">{{ $rapport['filtered_category'] ? 'Reste par frais' : 'Reste annuel' }}</div><div class="pdf-kpi-value">{{ number_format($rapport['totaux'][$rapport['filtered_category'] ? 'restant' : 'reste_annuel'], 0, ',', ' ') }}</div></td>
            <td class="pdf-kpi-cell"><div class="pdf-kpi-label">Échu impayé</div><div class="pdf-kpi-value">{{ number_format($rapport['totaux']['echu'], 0, ',', ' ') }}</div></td>
        </tr>
    </table>
    <p class="sfc-note">Montants dans la monnaie de l'établissement. Le reste par frais suit les imputations. Le reste annuel additionne les dettes positives par inscription, hors arriérés. La part à ventiler comprend les crédits. Les reliquats historiques ne sont pas ajoutés aux frais annuels une seconde fois. Les encaissements de caisse ne se déduisent pas d'une ventilation par catégorie. Pris en charge : versements d’organismes financeurs, nets, ventilés, validés et hors reliquats, à ne pas additionner aux règlements imputés.</p>
    <table class="pdf-detail-table sfc-report">
        <thead>
        <tr>
            <th>Classe</th><th>Effectif</th><th class="money">Attendu</th><th class="money">Réglé</th><th class="money">Pris en charge (net)</th>
            @unless($rapport['filtered_category'])<th class="money">Caisse nette</th><th class="money">Écart d'imputation</th>@endunless
            <th class="money">Reste par frais</th><th class="money">Échu</th><th class="money">Taux</th>
        </tr>
        </thead>
        <tbody>
        @forelse($rapport['classes'] as $ligne)
        <tr>
            <td>{{ $ligne['classe'] }}<div style="font-size:7pt;color:#64748b;">{{ $ligne['filiere'] }} · {{ $ligne['niveau'] }}</div></td>
            <td>{{ $ligne['effectif'] }}</td>
            @foreach(['attendu', 'regle'] as $col)<td class="money">{{ number_format($ligne[$col], 0, ',', ' ') }}</td>@endforeach
            <td class="money">{{ number_format($ligne['pris_en_charge'], 0, ',', ' ') }}<x-prises-en-charge :montants="$ligne['prises_en_charge']" /></td>
            @unless($rapport['filtered_category'])
                @foreach(['encaisse', 'ajustements'] as $col)<td class="money">{{ number_format($ligne[$col], 0, ',', ' ') }}</td>@endforeach
            @endunless
            @foreach(['restant', 'echu'] as $col)<td class="money">{{ number_format($ligne[$col], 0, ',', ' ') }}</td>@endforeach
            <td class="money">{{ $ligne['taux'] === null ? '—' : number_format($ligne['taux'], 1, ',', ' ') . ' %' }}</td>
        </tr>
        @empty
        <tr><td colspan="{{ $rapport['filtered_category'] ? 8 : 10 }}" style="text-align:center;">Aucune classe correspondante.</td></tr>
        @endforelse
        <tr class="total">
            <td>TOTAL GÉNÉRAL</td>
            <td>{{ $rapport['totaux']['effectif'] }}</td>
            @foreach(['attendu', 'regle'] as $col)<td class="money">{{ number_format($rapport['totaux'][$col], 0, ',', ' ') }}</td>@endforeach
            <td class="money">{{ number_format($rapport['totaux']['pris_en_charge'], 0, ',', ' ') }}<x-prises-en-charge :montants="$rapport['totaux']['prises_en_charge']" /></td>
            @unless($rapport['filtered_category'])
                @foreach(['encaisse', 'ajustements'] as $col)<td class="money">{{ number_format($rapport['totaux'][$col], 0, ',', ' ') }}</td>@endforeach
            @endunless
            @foreach(['restant', 'echu'] as $col)<td class="money">{{ number_format($rapport['totaux'][$col], 0, ',', ' ') }}</td>@endforeach
            <td class="money">{{ $rapport['totaux']['taux'] === null ? '—' : number_format($rapport['totaux']['taux'], 1, ',', ' ') . ' %' }}</td>
        </tr>
        </tbody>
    </table>
    @unless($rapport['filtered_category'])
        <p class="sfc-note">Situation annuelle par classe. Un crédit individuel ne réduit jamais le reste d’un autre inscrit. Le solde signé correspond à l’attendu moins le net validé.</p>
        <table class="pdf-detail-table sfc-report">
            <thead>
                <tr>
                    <th>Classe</th>
                    <th class="money">Net validé année</th>
                    <th class="money">Solde annuel signé</th>
                    <th class="money">Reste annuel</th>
                    <th class="money">À ventiler</th>
                    <th class="money">Dont crédits</th>
                </tr>
            </thead>
            <tbody>
                @foreach($rapport['classes']->concat([['classe' => 'TOTAL GÉNÉRAL', ...$rapport['totaux']]]) as $ligne)
                    <tr @class(['total' => $loop->last])>
                        <td>{{ $ligne['classe'] }}</td>
                        @foreach(['net_valide', 'solde_annuel', 'reste_annuel', 'a_ventiler', 'credit'] as $champ)
                            <td class="money">{{ number_format($ligne[$champ], 0, ',', ' ') }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endunless
</x-pdf-document>
