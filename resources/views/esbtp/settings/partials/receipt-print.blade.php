@php
    $receiptProfile = app(\App\Support\ReceiptPrintSettings::class)->read();
    $receiptTemplates = \App\Support\ReceiptTemplate::cases();
    $receiptFields = \App\Support\ReceiptPrintSettings::fields($receiptProfile->active);
    $receiptConfig = [
        'active' => $receiptProfile->active->value,
        'fields' => [],
        'values' => [],
        'notices' => [],
        'urls' => ['save' => route('esbtp.settings.receipt-print'), 'preview' => route('esbtp.settings.receipt-preview')],
    ];
    foreach ($receiptTemplates as $template) {
        $receiptConfig['fields'][$template->value] = \App\Support\ReceiptPrintSettings::fields($template);
        $receiptConfig['values'][$template->value] = $receiptProfile->valeurs($template);
        $receiptConfig['notices'][$template->value] = $template->notice();
    }
@endphp
<style>
    .rcm-modeles { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(260px, 100%), 1fr)); gap: 12px; margin: 1rem 0; border: 0; padding: 0; }
    .rcm-modeles legend { grid-column: 1 / -1; float: none; margin: 0; }
    .rcm-modele { display: flex; gap: 12px; align-items: flex-start; padding: 12px; border: 1px solid #dce3ef; border-radius: 12px; background: #fff; cursor: pointer; }
    .rcm-modele:focus-within { outline: 2px solid #5e91de; outline-offset: 2px; }
    .rcm-modele--choisi { border-color: #0453cb; box-shadow: inset 0 0 0 1px #0453cb; }
    .rcm-modele img { width: 92px; height: auto; border: 1px solid #e2e8f0; border-radius: 4px; flex-shrink: 0; }
    .rcm-modele input { margin-right: 6px; accent-color: #0453cb; }
    .rcm-modele strong { color: #1e293b; }
    .rcm-modele p { margin: 4px 0 8px; font-size: .84rem; color: #64748b; }
    .rcm-etat { display: inline-block; font-size: .74rem; font-weight: 700; padding: 2px 8px; border-radius: 6px; background: rgba(4,83,203,.08); color: #0453cb; }
    .rcm-etat--attente { background: rgba(245,158,11,.12); color: #92400e; }
    .rcm-info { padding: 10px 12px; border-radius: 8px; background: rgba(4,83,203,.06); color: #1e293b; font-size: .88rem; }
    .rcm-grille { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(210px, 100%), 1fr)); gap: 12px; }
    .rcm-bornes { font-size: .76rem; color: #64748b; }
    #receipt-print-settings summary { min-height: 44px; display: list-item; padding-top: 10px; cursor: pointer; }
    .rcm-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .rcm-actions .btn { min-height: 44px; }
    @@media (max-width: 576px) { .rcm-grille input { font-size: 16px; } .rcm-actions .btn { width: 100%; } }
</style>
<div class="mt-4" id="receipt-print-settings" x-data="receiptPrintSettings()">
    <div class="section-header">
        <div class="section-icon pdf"><i class="fas fa-print"></i></div>
        <div><h3 class="section-title">Impression des reçus A4</h3>
            <p class="section-description">Choisissez le modèle imprimé par votre établissement. Les deux modèles portent les mêmes informations et deux exemplaires par feuille. Les écritures comptables et les bulletins ne changent pas.</p></div>
    </div>

    <fieldset class="rcm-modeles" :disabled="busy">
        <legend class="form-label-modern">Modèle du reçu</legend>
        @foreach ($receiptTemplates as $template)
            <label class="rcm-modele {{ $template === $receiptProfile->active ? 'rcm-modele--choisi' : '' }}" :class="{ 'rcm-modele--choisi': template === '{{ $template->value }}' }">
                <img src="{{ asset('images/recus/modele-'.$template->value.'.webp') }}" width="92" height="130" loading="lazy" alt="Aperçu du {{ mb_strtolower($template->label(), 'UTF-8') }}">
                <span>
                    <input type="radio" value="{{ $template->value }}" x-model="template" @change="choisir()" @checked($template === $receiptProfile->active)><strong>{{ $template->label() }}</strong>
                    <p>{{ $template->description() }}</p>
                    <span class="rcm-etat" x-show="active === '{{ $template->value }}'" @if($template !== $receiptProfile->active) x-cloak @endif>Utilisé actuellement</span>
                    <span class="rcm-etat rcm-etat--attente" x-show="modifie('{{ $template->value }}')" x-cloak>Réglages non enregistrés</span>
                </span>
            </label>
        @endforeach
    </fieldset>
    <p class="rcm-info" x-show="notices[template]" x-text="notices[template]" @if(! $receiptProfile->active->notice()) x-cloak @endif></p>

    <div class="rcm-actions">
        <button type="button" class="btn btn-outline-primary" @click="preview()" :disabled="busy">
            <i class="fas fa-eye"></i> <span x-text="busy ? 'Génération…' : 'Voir le PDF avant d’enregistrer'">Voir le PDF avant d’enregistrer</span>
        </button>
        <button type="button" class="btn btn-primary" @click="save()" :disabled="busy"><i class="fas fa-save"></i> Enregistrer et utiliser ce modèle</button>
    </div>
    <p class="mt-2" role="status" x-text="message"></p>
    <template x-if="url"><iframe :src="url" title="Aperçu PDF de démonstration" style="width:100%;height:650px;border:1px solid #cbd5e1"></iframe></template>
    <h4 class="form-label-modern mt-3">Personnaliser ce modèle</h4>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <button type="button" class="btn btn-outline-primary" @click="preset('compact')" :disabled="busy">Compact</button>
        <button type="button" class="btn btn-outline-primary" @click="preset('default')" :disabled="busy">Réinitialiser ce modèle</button>
        <button type="button" class="btn btn-outline-primary" @click="preset('large')" :disabled="busy">Grande lisibilité</button>
    </div>
    @foreach (['font_' => 'Tailles des textes', 'layout' => 'Marges, logo et espacements'] as $prefix => $heading)
        <details class="mb-3">
            <summary class="fw-semibold mb-2">{{ $heading }}</summary>
            <div class="rcm-grille">
                @foreach ($receiptFields as $key => $field)
                    @continue(($prefix === 'font_') !== str_starts_with($key, 'font_'))
                    <div>
                        <label class="form-label-modern" for="receipt-{{ $key }}">{{ $field['label'] }} @if($field['unit'])({{ $field['unit'] }})@endif</label>
                        <input id="receipt-{{ $key }}" type="number" inputmode="decimal" class="form-control form-control-modern"
                               min="{{ $field['min'] }}" max="{{ $field['max'] }}" step="{{ $field['step'] }}"
                               :min="fields[template].{{ $key }}.min" :max="fields[template].{{ $key }}.max"
                               x-model.number="values[template].{{ $key }}" @change="borner('{{ $key }}')" @keydown.enter.prevent :disabled="busy">
                        <span class="rcm-bornes" x-text="bornes('{{ $key }}')"></span>
                    </div>
                @endforeach
            </div>
        </details>
    @endforeach
    <small class="text-muted">L’aperçu utilise des données fictives et le même moteur que l’impression. Un reçu très chargé resserre d’abord les espacements, puis les polices, sans rien supprimer. Imprimez à 100 %, sans « ajuster à la page ».</small>
</div>
<script>
    window.receiptPrintSettings = function () {
        const config = @json($receiptConfig);
        const copie = (objet) => JSON.parse(JSON.stringify(objet));

        return {
            ...copie(config), template: config.active, saved: copie(config.values), busy: false, message: '', url: null,
            modifie(template) { return JSON.stringify(this.values[template]) !== JSON.stringify(this.saved[template]); },
            choisir() {
                this.fermerApercu();
                this.message = this.template === this.active ? '' : 'Modèle choisi. Il sera utilisé après l’enregistrement.';
            },
            bornes(key) { const f = this.fields[this.template][key]; return 'De ' + f.min + ' à ' + f.max + (f.unit ? ' ' + f.unit : ''); },
            borner(key) {
                const field = this.fields[this.template][key];
                const saisie = Number(this.values[this.template][key]);
                let valeur = Number.isFinite(saisie) && this.values[this.template][key] !== '' ? saisie : field.default;
                valeur = Math.min(field.max, Math.max(field.min, valeur));
                valeur = Number((field.min + Math.round((valeur - field.min) / field.step) * field.step).toFixed(2));
                this.message = '';
                if (valeur !== saisie) {
                    this.message = field.label + ' : ' + this.bornes(key).toLowerCase() + ' pour ce modèle. Valeur ramenée à ' + valeur + '.';
                    window.dispatchEvent(new CustomEvent('toast', {detail: {type: 'warning', message: this.message}}));
                }
                this.values[this.template][key] = valeur;
            },
            preset(mode) {
                for (const [key, field] of Object.entries(this.fields[this.template])) {
                    let value = field.default;
                    if (key.startsWith('font_') && mode === 'large') value = Math.min(field.max, value + 1);
                    if (mode === 'compact' && (key.startsWith('font_') || ['padding', 'gap', 'line_height'].includes(key))) value = field.min;
                    this.values[this.template][key] = value;
                }
            },
            async envoyer(url, succes) {
                if (this.busy) return;
                this.busy = true; this.message = '';
                try {
                    const form = new FormData();
                    form.set('_token', document.querySelector('meta[name="csrf-token"]').content);
                    form.set('receipt_template', this.template);
                    for (const [key, value] of Object.entries(this.values[this.template])) form.set('setting_receipt_print_' + key, value);
                    const response = await fetch(url, {method: 'POST', body: form, headers: {'Accept': 'application/json'}});
                    if (!response.ok) {
                        const error = await response.json().catch(() => ({}));
                        throw new Error(error.message || 'Opération impossible. Réessayez.');
                    }
                    await succes(response);
                } catch (e) { this.message = e.message; } finally { this.busy = false; }
            },
            save() {
                return this.envoyer(this.urls.save, async (response) => {
                    const result = await response.json();
                    this.active = result.template;
                    this.saved[this.active] = copie(this.values[this.active]);
                    this.message = result.message;
                    this.fermerApercu();
                    window.dispatchEvent(new CustomEvent('toast', {detail: {type: 'success', message: this.message}}));
                });
            },
            preview() {
                return this.envoyer(this.urls.preview, async (response) => {
                    const pdf = await response.blob();
                    this.fermerApercu();
                    this.url = URL.createObjectURL(pdf);
                    const niveau = Number(response.headers.get('X-Receipt-Adaptation'));
                    this.message = response.headers.get('X-Receipt-Pages') + ' page A4, deux exemplaires. '
                        + (['Réglages exacts.', 'Espacements resserrés.', 'Typographie harmonisée.', 'Plus petites tailles lisibles.'][niveau] || '');
                });
            },
            fermerApercu() { if (this.url) URL.revokeObjectURL(this.url); this.url = null; },
            destroy() { this.fermerApercu(); },
        };
    };
</script>
