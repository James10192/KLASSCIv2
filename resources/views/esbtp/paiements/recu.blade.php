<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Reçu de Paiement - {{ $paiement->numero_recu }}</title>
    @php
        $print = $receiptPrint ?? \App\Support\ReceiptPrintSettings::defaults();
        $pdfCfg  = $pdfCfg ?? \App\Helpers\SettingsHelper::getPdfSettings();
        $primary = $pdfCfg['primary_color'] ?? '#0453cb';
        $categoryName = null;
        if ($paiement->fraisCategory) {
            $categoryName = $paiement->fraisCategory->name;
        } elseif ($paiement->categorie) {
            $categoryName = $paiement->categorie->nom ?? null;
        }
        $copies = [
            'EXEMPLAIRE ÉLÈVE / PARENT — à conserver',
            'EXEMPLAIRE CAISSE — à archiver',
        ];
    @endphp
    <style>
        @page { size: A4 portrait; margin: {{ $print['margin_top'] }}mm {{ $print['margin_right'] }}mm {{ $print['margin_bottom'] }}mm {{ $print['margin_left'] }}mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: {{ $print['font_student'] }}pt; margin: 0; padding: 0; color: #1e293b; line-height: {{ $print['line_height'] }}; }
        table { width: 100%; border-collapse: collapse; }
        .copy-wrap { page-break-inside: avoid; position: relative; }
        .meta, .fees, .vers { table-layout: fixed; }
        .meta td, .fees td, .vers td { word-wrap: break-word; }
        .document-watermark { position: absolute; top: 25%; left: {{ (100 - $print['watermark_size']) / 2 }}%; width: {{ $print['watermark_size'] }}%; opacity: {{ $print['watermark_opacity'] / 100 }}; z-index: 0; text-align: center; }
        .document-watermark img { max-width: 100%; max-height: 55mm; }
        .cut-cell { padding: {{ max(3, $print['cut_height'] / 2) }}mm 0; line-height: 1.1; text-align: center; font-size: {{ $print['font_cut'] }}pt; color: #64748b; }
        .cut-cell table { table-layout: fixed; }
        .cut-cell td { padding: 0; vertical-align: middle; }
        .cut-rule { height: 0; border-top: 0.5pt dashed #94a3b8; }
        .header-section, .copy-bar, .meta, .amount-section, .fees, .reste, .vers, .encaissed, .signs { margin-bottom: {{ $print['gap'] }}mm; }
        .meta td, .fees td, .vers td, .amount-section td, .reste td, .encaissed td { padding: {{ $print['padding'] }}mm 1.2mm; vertical-align: middle; }
        .meta td, .fees td, .vers td { border-bottom: 0.35pt solid #e2e8f0; vertical-align: top; }
        .meta .audit-row td { color: #475569; background: #f8fafc; }
        .meta .lbl { margin-bottom: 0.45mm; }
        .meta .val { line-height: 1.12; }
        .audit-row .rf-timestamp { display: inline; }
        /* Le bandeau commun des exports PDF, adapté uniquement aux dimensions du reçu. */
        .header-section .pdf-banner-logo-cell { width: 16%; padding: {{ $print['padding'] + 0.8 }}mm 1.5mm; }
        .header-section .pdf-banner-logo-frame { padding: 0.8mm; }
        .header-section .pdf-banner-logo { max-height: {{ $print['logo_height'] }}mm; max-width: {{ $print['logo_width'] }}mm; }
        .header-section .pdf-banner-info-cell { padding: {{ $print['padding'] + 0.8 }}mm 2mm; word-wrap: break-word; }
        .header-section .pdf-school-name { font-size: {{ $print['font_school'] }}pt; margin: 0; line-height: 1.12; }
        .header-section .pdf-school-meta { font-size: {{ $print['font_contact'] }}pt; margin: 0 0 0.5mm; line-height: 1.12; }
        .header-section .pdf-banner-divider { padding-top: 0.5mm; }
        .header-section .pdf-banner-title { font-size: {{ $print['font_title'] }}pt; letter-spacing: 0; line-height: 1.12; }
        .header-section .pdf-banner-subtitle { font-size: {{ $print['font_year'] }}pt; margin: 0; }
        /* Six espaces extensibles identiques, sans déformer la zone de signature. */
        .receipt-air { font-size: 0; line-height: 0; margin: 0; padding: 0; }
        #receipt-copy-0 .receipt-air { height: {{ (float) ($receiptEspaces[0] ?? 0) / 6 }}pt; }
        #receipt-copy-1 .receipt-air { height: {{ (float) ($receiptEspaces[1] ?? 0) / 6 }}pt; }
        .copy-bar { table-layout: fixed; }
        .copy-bar td { vertical-align: middle; padding: {{ $print['padding'] }}mm 0; word-wrap: break-word; }
        .copy-tag { width: 62%; }
        .copy-num { width: 38%; }
        .meta .fee-category { border-bottom: 0; }
        .amount-section, .reste, .encaissed, .signs { table-layout: fixed; }
        .amount-section td, .reste td, .encaissed td, .signs td { word-wrap: break-word; }
        .copy-tag { font-size: {{ $print['font_copy'] }}pt; font-weight: bold; color: {{ $primary }}; text-transform: uppercase; }
        .copy-num { text-align: right; font-size: {{ $print['font_label'] }}pt; color: #475569; }
        .copy-num-val { font-size: {{ $print['font_number'] }}pt; font-weight: bold; color: {{ $primary }}; }
        .lbl { font-size: {{ $print['font_label'] }}pt; color: #475569; text-transform: uppercase; }
        .val { font-weight: bold; word-wrap: break-word; }
        .mono { font-family: DejaVu Sans, sans-serif; }
        .badge { font-size: {{ $print['font_status'] }}pt; font-weight: bold; text-transform: uppercase; }
        .badge-success { color: #166534; } .badge-warning { color: #92400e; } .badge-danger { color: #991b1b; }
        .amount-section td { background: #f1f5f9; padding: {{ $print['padding'] + 0.5 }}mm 2mm; }
        .amount-section .amount-main { width: 44%; border-left: 1.5pt solid {{ $primary }}; }
        .amount-label { color: #475569; font-size: {{ $print['font_amount_label'] }}pt; font-weight: bold; text-transform: uppercase; margin-bottom: 0.4mm; }
        .amount-value { color: {{ $primary }}; font-size: {{ $print['font_amount'] }}pt; font-weight: bold; line-height: 1.12; }
        .amount-value span { font-size: {{ $print['font_currency'] }}pt; }
        .amount-words { color: #334155; font-size: {{ $print['font_words'] }}pt; word-wrap: break-word; }
        .fees td { font-size: {{ $print['font_fee'] }}pt; width: {{ 100 / $print['fee_columns'] }}%; }
        .chk { font-size: {{ $print['font_check'] }}pt; font-weight: bold; color: {{ $primary }}; }
        .chk-off { color: #475569; } .fee-now { font-weight: bold; }
        .fee-note { font-size: {{ $print['font_fee_note'] }}pt; color: #475569; }
        .vers td { width: 50%; }
        .vers-lbl { font-size: {{ $print['font_history_label'] }}pt; color: #475569; font-weight: bold; text-transform: uppercase; }
        .vers-ligne { font-size: {{ $print['font_history'] }}pt; }
        .reste-lbl { width: 18%; background: #f1f5f9; color: #475569; font-size: {{ $print['font_total_label'] }}pt; font-weight: bold; text-transform: uppercase; }
        .reste-val { width: 32%; background: #f1f5f9; color: {{ $primary }}; font-size: {{ $print['font_total'] }}pt; font-weight: bold; }
        .reste-val.rf-balance { font-size: {{ $print['font_balance'] }}pt; }
        .encaissed-lbl { width: 24%; font-size: {{ $print['font_cashier_label'] }}pt; color: #475569; font-weight: bold; }
        .encaissed-val { font-size: {{ $print['font_cashier'] }}pt; color: {{ $primary }}; font-weight: bold; }
        .signs td { width: 50%; text-align: center; vertical-align: top; padding: 0 4mm; }
        .sign-title { font-size: {{ $print['font_signature_title'] }}pt; font-weight: bold; color: {{ $primary }}; margin-bottom: {{ $print['signature_space'] }}mm; }
        .sign-line { border-top: 0.7pt solid {{ $primary }}; font-size: {{ $print['font_signature'] }}pt; }
        .footer-section { border-top: 0.5pt solid {{ $primary }}; text-align: center; }
        .footer-warning { font-size: {{ $print['font_notice'] }}pt; color: #475569; padding-top: 0.4mm; }
        .footer-contact { font-size: {{ $print['font_footer'] }}pt; color: #475569; }

        .rf-student { font-size: {{ $print['font_student'] }}pt; }
        .rf-matricule { font-size: {{ $print['font_matricule'] }}pt; }
        .rf-filiere { font-size: {{ $print['font_filiere'] }}pt; }
        .rf-niveau { font-size: {{ $print['font_niveau'] }}pt; }
        .rf-date { font-size: {{ $print['font_date'] }}pt; }
        .rf-timestamp { font-size: {{ $print['font_timestamp'] }}pt; }
        .rf-affectation { font-size: {{ $print['font_affectation'] }}pt; }
        .rf-mode { font-size: {{ $print['font_mode'] }}pt; }
        .rf-status { font-size: {{ $print['font_status'] }}pt; }
        .rf-category { font-size: {{ $print['font_category'] }}pt; }
        .rf-reglement { font-size: {{ $print['font_reglement'] }}pt; }
        .rf-tranche { font-size: {{ $print['font_tranche'] }}pt; }
        .rf-reference { font-size: {{ $print['font_reference'] }}pt; }

        .rf-fee_note { font-size: {{ $print['font_fee_note'] }}pt; }

        .rf-balance { font-size: {{ $print['font_balance'] }}pt; }

    </style>
</head>
<body>
    @php
        $logoBase64Wm = array_key_exists('logo_watermark_base64', $settings)
            ? $settings['logo_watermark_base64']
            : app(\App\Services\Paiements\LogoRecu::class)->preparer(
                \App\Helpers\SettingsHelper::get('school_logo'), false, true
            )['filigrane'];
        $recuVentilation = $recuVentilation ?? $paiement->ventilation();
    @endphp
    @foreach ($copies as $copyTag)
        <div class="copy-wrap" id="receipt-copy-{{ $loop->index }}">
            @if($print['watermark_opacity'] > 0 && $logoBase64Wm)
                <div class="document-watermark"><img src="{{ $logoBase64Wm }}" alt=""></div>
            @endif
            @include('esbtp.paiements.partials.recu-exemplaire', [
                'copyTag' => ($receiptDemo ?? false) ? $copyTag.' — DÉMONSTRATION NON VALABLE' : $copyTag,
                'paiement' => $paiement,
                'settings' => $settings,
                'primary' => $primary,
                'pdfCfg' => $pdfCfg,
                'copyIndex' => $loop->index,
                'categoryName' => $categoryName,
                'recuVentilation' => $recuVentilation,
                'fraisLignes' => $fraisLignes ?? collect(),
                'resteAPayer' => $resteAPayer ?? 0,
                'totalVerse' => $totalVerse ?? 0,
                'versementsAvant' => $versementsAvant ?? collect(),
                'versementsApres' => $versementsApres ?? collect(),
                'affectationLabel' => $affectationLabel ?? '—',
            ])
        </div>
        @if (! $loop->last)
            <div class="cut-cell" id="receipt-cut">
                <table width="100%" border="0" cellspacing="0" cellpadding="0"><tr>
                    <td width="36%"><div class="cut-rule"></div></td>
                    <td width="28%" id="receipt-cut-label" style="text-align: center;">✂ Couper ici</td>
                    <td width="36%"><div class="cut-rule"></div></td>
                </tr></table>
            </div>
        @endif
    @endforeach
</body>
</html>
