<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Reçu de Paiement - {{ $paiement->numero_recu }}</title>
    @php
        $receiptTemplate = $receiptTemplate ?? \App\Support\ReceiptTemplate::Modern;
        $template = $receiptTemplate->value;
        $print = $receiptPrint ?? \App\Support\ReceiptPrintSettings::defaults($receiptTemplate);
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
        /* Six espaces extensibles identiques, sans déformer la zone de signature. */
        .receipt-air { font-size: 0; line-height: 0; margin: 0; padding: 0; }
        #receipt-copy-0 .receipt-air { height: {{ (float) ($receiptEspaces[0] ?? 0) / 6 }}pt; }
        #receipt-copy-1 .receipt-air { height: {{ (float) ($receiptEspaces[1] ?? 0) / 6 }}pt; }
        .copy-bar { table-layout: fixed; }
        .copy-tag { width: 62%; }
        .copy-num { width: 38%; }
        .amount-section, .reste, .encaissed, .signs { table-layout: fixed; }
        .amount-section td, .reste td, .encaissed td, .signs td { word-wrap: break-word; }
        @include('esbtp.paiements.recu.'.$template.'.styles')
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
        /* Réserve manuscrite : jamais moins de 15 mm, quel que soit le modèle. */
        .sign-title { margin-bottom: {{ $print['signature_space'] }}mm; }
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
