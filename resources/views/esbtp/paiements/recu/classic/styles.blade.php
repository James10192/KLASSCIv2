{{-- Reçu historique (avant #1880) : mêmes couleurs, cadres et proportions. Les tailles
     étaient en pixels à 150 dpi, soit 5,5 pt pour le texte courant ; elles viennent
     désormais des réglages, jamais sous 7 pt. --}}
@php
    $vert = '#059669';
    $cellule = $print['padding'].'mm 1.5mm';
    $fondPrimaire = $pdfCfg['header_text_on_primary'] ?? $pdfCfg['header_text_on_bg'] ?? $pdfCfg['header_text_color'] ?? '#ffffff';
@endphp
.header-section { border-radius: 4px; }
.header-section, .copy-bar, .meta, .amount-section, .fees, .reste, .vers, .encaissed { margin-bottom: {{ $print['gap'] }}mm; }
.hdr td { background-color: {{ $pdfCfg['header_bg_color'] ?? $primary }}; color: {{ $pdfCfg['header_text_on_bg'] ?? $pdfCfg['header_text_color'] ?? '#ffffff' }}; vertical-align: middle; }
.hdr { table-layout: fixed; }
.hdr .hdr-logo { width: 16%; padding: 0.8mm 1.5mm; text-align: center; border-right: 1pt solid rgba(255,255,255,0.2); }
.hdr .hdr-logo img { max-height: {{ $print['logo_height'] }}mm; max-width: {{ $print['logo_width'] }}mm; }
.hdr .hdr-k { font-size: {{ $print['font_school'] * 1.6 }}pt; font-weight: bold; opacity: 0.4; }
.hdr .hdr-info { width: 84%; padding: 0.8mm 2mm; word-wrap: break-word; }
.hdr-school { font-size: {{ $print['font_school'] }}pt; font-weight: bold; }
.hdr-contact { font-size: {{ $print['font_contact'] }}pt; opacity: 0.85; margin-bottom: 0.4mm; }
.hdr-title { border-top: 0.5pt solid rgba(255,255,255,0.3); padding-top: 0.4mm; }
.hdr-title td { padding: 0; }
.hdr-title .t { width: 60%; font-size: {{ $print['font_title'] }}pt; font-weight: bold; letter-spacing: 0.2pt; }
.hdr-title .y { width: 40%; font-size: {{ $print['font_year'] }}pt; opacity: 0.8; text-align: right; }

.copy-bar td { vertical-align: middle; word-wrap: break-word; padding: 0.3mm 0; }
.copy-tag { font-size: {{ $print['font_copy'] }}pt; font-weight: bold; color: {{ $primary }}; letter-spacing: 0.04em; text-transform: uppercase; }
.copy-num { text-align: right; font-size: {{ $print['font_label'] }}pt; font-weight: bold; color: #64748b; text-transform: uppercase; }
.copy-num-val { font-size: {{ $print['font_number'] }}pt; font-weight: bold; color: {{ $primary }}; background-color: #f8fafc; padding: 0.3mm 1.3mm; border: 0.7pt solid {{ $primary }}; border-radius: 2px; }

.meta td { width: 25%; border: 0.4pt solid #cbd5e1; padding: {{ $cellule }}; vertical-align: top; }
.lbl { font-size: {{ $print['font_label'] }}pt; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em; }
.val { font-weight: bold; color: #1e293b; }
.mono { font-family: 'Courier New', monospace; }
.badge { font-size: {{ $print['font_status'] }}pt; font-weight: bold; text-transform: uppercase; padding: 0.1mm 1mm; border-radius: 4px; }
.badge-success { background-color: #dcfce7; color: #166534; border: 0.5pt solid #86efac; }
.badge-warning { background-color: #fef3c7; color: #92400e; border: 0.5pt solid #fcd34d; }
.badge-danger { background-color: #fee2e2; color: #991b1b; border: 0.5pt solid #fca5a5; }

.amount-section td { padding: {{ $print['padding'] + 0.3 }}mm 2mm; vertical-align: middle; background-color: #ecfdf5; }
.amount-section .amount-label { width: 22%; background-color: {{ $vert }}; color: #ffffff; font-size: {{ $print['font_amount_label'] }}pt; font-weight: bold; text-transform: uppercase; }
.amount-section .amount-value { width: 30%; font-size: {{ $print['font_amount'] }}pt; font-weight: bold; color: {{ $vert }}; }
.amount-value span { font-size: {{ $print['font_currency'] }}pt; }
.amount-section .amount-words { font-size: {{ $print['font_words'] }}pt; font-style: italic; color: #475569; }

.fees td { width: {{ 100 / $print['fee_columns'] }}%; font-size: {{ $print['font_fee'] }}pt; vertical-align: middle; }
.vers td { width: 50%; vertical-align: top; }
.fees td, .vers td { border: 0.4pt solid #cbd5e1; padding: {{ $cellule }}; }
.chk { font-size: {{ $print['font_check'] }}pt; font-weight: bold; color: {{ $primary }}; }
.chk-off { color: #94a3b8; }
.fee-now { font-weight: bold; }
.fee-note { font-size: {{ $print['font_fee_note'] }}pt; color: #64748b; }
.vers-lbl { font-size: {{ $print['font_history_label'] }}pt; color: #64748b; font-weight: bold; text-transform: uppercase; letter-spacing: 0.04em; }
.vers-ligne { font-size: {{ $print['font_history'] }}pt; color: #1e293b; }

.reste td, .encaissed td { padding: {{ $print['padding'] + 0.3 }}mm 2mm; vertical-align: middle; }
.reste-lbl { width: 18%; background-color: {{ $primary }}; color: {{ $fondPrimaire }}; font-size: {{ $print['font_total_label'] }}pt; font-weight: bold; text-transform: uppercase; }
.reste-val { width: 32%; background-color: #eff6ff; color: {{ $primary }}; font-size: {{ $print['font_total'] }}pt; font-weight: bold; }
.reste-val.rf-balance { font-size: {{ $print['font_balance'] }}pt; }
.encaissed td { background-color: #f8fafc; }
.encaissed-lbl { width: 22%; font-size: {{ $print['font_cashier_label'] }}pt; font-weight: bold; color: #64748b; text-transform: uppercase; border-left: 1.5pt solid {{ $primary }}; }
.encaissed-val { font-size: {{ $print['font_cashier'] }}pt; font-weight: bold; color: {{ $primary }}; }

.signs td { width: 50%; text-align: center; vertical-align: top; padding: 0 6mm; }
.sign-title { font-size: {{ $print['font_signature_title'] }}pt; font-weight: bold; color: {{ $primary }}; text-transform: uppercase; }
.sign-line { border-top: 0.7pt solid {{ $primary }}; padding-top: 0.4mm; font-size: {{ $print['font_signature'] }}pt; font-weight: bold; }
.footer-section { border-top: 0.7pt solid {{ $primary }}; padding-top: 0.4mm; text-align: center; }
.footer-warning { font-size: {{ $print['font_notice'] }}pt; font-weight: bold; color: #dc2626; }
.footer-contact { font-size: {{ $print['font_footer'] }}pt; color: #64748b; }
