(() => {
    const sheet = document.querySelector('.ob-sheet');
    const fields = () => Array.from(sheet.querySelectorAll('input[name]:not([type=hidden]),select[name]'))
        .filter(el => !el.disabled && !el.closest('form[hidden]'));
    const snapshot = () => Object.fromEntries(fields()
        .filter(el => el.checked || !['radio', 'checkbox'].includes(el.type))
        .map(el => [el.name, el.value.trim()]));
    const currentValues = () => ({...Object.fromEntries(fields().map(el => [el.name, ''])), ...snapshot()});
    const clearSuggestion = () => document.querySelector('[data-demo-suggestion]')?.remove();
    const guide = document.querySelector('.ast-guide');
    const initial = guide?.textContent;
    function updateGuide() {
        if (!guide) return;
        const {staff, mode} = currentValues();
        const label = {bts: 'BTS', lmd: 'LMD', mixte: 'BTS et LMD'}[mode];
        if (document.querySelector('[data-demo-suggestion]') && (staff || label)) {
            guide.textContent = 'Choix actuel · ' + (staff || label) + '. Une modification attend votre confirmation.';
            return;
        }
        guide.textContent = staff
            ? 'Camille Exemple · ' + staff + '. Si ce choix vous convient, cliquez sur « Simuler l’invitation ».'
            : label ? 'Formation sélectionnée · ' + label + '. Vérifiez votre choix puis cliquez sur « Continuer ».' : initial;
    }
    sheet.addEventListener('input', clearSuggestion);
    sheet.addEventListener('submit', clearSuggestion);
    document.querySelector('.ast-root')?.addEventListener('click', () => queueMicrotask(updateGuide));
    sheet.addEventListener('change', () => { clearSuggestion(); updateGuide(); });
    updateGuide();
    function description(el, value) {
        if (el.name === 'mode') return {bts: 'BTS', lmd: 'LMD', mixte: 'BTS et LMD'}[value];
        if (el.name === 'staff') return value;
        if (el.tagName === 'SELECT') return Array.from(el.options).find(opt => opt.value === value).textContent.trim();
        const label = el.labels?.[0]?.textContent.trim() || 'Valeur';
        return label + ' ' + (el.type === 'date' ? value.split('-').reverse().join('/') : value);
    }
    function suggest(values, previous, panel) {
        const changes = fields().filter(el => Object.hasOwn(values,el.name)
            && el.type !== 'checkbox' && (el.type !== 'radio' || el.value === values[el.name])
            && (el.tagName !== 'SELECT' || Array.from(el.options).some(opt => opt.value === values[el.name]))
            && String(values[el.name]) !== previous[el.name]);
        if (!changes.length) return;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'ast-suggestion';
        button.dataset.demoSuggestion = '';
        button.textContent = 'Préremplir · ' + changes.map(el => description(el, values[el.name])).join(' · ');
        button.onclick = () => {
            for (const el of changes) {
                if (el.type === 'radio') el.checked = true;
                else el.value = String(values[el.name]).slice(0,255);
                el.dispatchEvent(new Event('change',{bubbles:true}));
            }
            button.remove();
            changes.find(el => el.offsetWidth)?.focus();
        };
        panel.$refs.saisie.parentElement.before(button);
        updateGuide();
    }
    window.dialogueDemo = async (panel, question) => {
        clearSuggestion();
        updateGuide();
        const values = currentValues();
        const action = Array.from(sheet.querySelectorAll('button.ob-primary'))
            .find(button => button.offsetWidth && !button.disabled)?.textContent.trim();
        const demo = panel.cfg.simulation;
        panel.controleur = new AbortController();
        const response = await fetch(panel.cfg.routes.message, {
            method: 'POST', headers: panel.enTetes('application/json'), signal: panel.controleur.signal,
            body: JSON.stringify({
                message: question, step: demo.step, action, fields: values, nouveau: !!demo.nouveau,
                branche: sheet.querySelector('input[name="branche"]')?.value,
                recap: !!sheet.querySelector('input[name="ticket"]'),
                section: Array.from(sheet.querySelectorAll('legend')).find(el => el.offsetWidth)?.textContent.trim()
            })
        });
        if (!response.ok || response.redirected) throw panel.erreurHttp(response.status);
        const result = await response.json();
        demo.nouveau = false;
        if (JSON.stringify(currentValues()) !== JSON.stringify(values)) {
            return {texte: 'Le formulaire a changé depuis votre question. Je conserve votre saisie. Vous pouvez me demander de la vérifier.'};
        }
        suggest(result.champs, values, panel);
        return result;
    };
})();
