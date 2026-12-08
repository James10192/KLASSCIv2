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
.copy-bar td { vertical-align: middle; padding: {{ $print['padding'] }}mm 0; word-wrap: break-word; }
.meta .fee-category { border-bottom: 0; }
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
.sign-title { font-size: {{ $print['font_signature_title'] }}pt; font-weight: bold; color: {{ $primary }}; }
.sign-line { border-top: 0.7pt solid {{ $primary }}; font-size: {{ $print['font_signature'] }}pt; }
.footer-section { border-top: 0.5pt solid {{ $primary }}; text-align: center; }
.footer-warning { font-size: {{ $print['font_notice'] }}pt; color: #475569; padding-top: 0.4mm; }
.footer-contact { font-size: {{ $print['font_footer'] }}pt; color: #475569; }
