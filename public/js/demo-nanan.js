(() => {
    const sheet = document.querySelector('.ob-sheet');
    const fields = () => Array.from(sheet.querySelectorAll('input[name]:not([type=hidden]),select[name]'))
        .filter(el => !el.disabled && !el.closest('form[hidden]'));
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
        button.textContent = 'Préremplir · ' + changes.map(el => values[el.name]).join(' · ');
        button.onclick = () => {
            for (const el of changes) {
                if (el.type === 'radio') el.checked = true;
                else el.value = String(values[el.name]).slice(0,255);
                el.dispatchEvent(new Event('change',{bubbles:true}));
            }
            button.remove();
            panel.fermer();
            changes.find(el => el.offsetWidth)?.focus();
        };
        panel.$refs.saisie.parentElement.before(button);
    }
    window.dialogueDemo = async (panel, question) => {
        document.querySelector('[data-demo-suggestion]')?.remove();
        const values = Object.fromEntries(fields().map(el => [el.name,el.type === 'radio' ? '' : el.value]));
        fields().filter(el => el.checked).forEach(el => values[el.name] = el.value);
        const demo = panel.cfg.simulation;
        panel.controleur = new AbortController();
        const response = await fetch(panel.cfg.routes.message, {
            method: 'POST', headers: panel.enTetes('application/json'), signal: panel.controleur.signal,
            body: JSON.stringify({message: question, step: demo.step, fields: values, nouveau: !!demo.nouveau})
        });
        if (!response.ok || response.redirected) throw panel.erreurHttp(response.status);
        const result = await response.json();
        demo.nouveau = false;
        suggest(result.champs, values, panel);
        return result;
    };
})();
