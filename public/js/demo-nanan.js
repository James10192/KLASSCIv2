(() => {
    const form = document.querySelector('#ask');
    const log = document.querySelector('#messages');
    const message = form.elements.message;
    const feedback = document.querySelector('#feedback');
    const sheet = document.querySelector('.ob-sheet');
    const fields = () => Array.from(sheet.querySelectorAll('input[name]:not([type=hidden]),select[name]'))
        .filter(el => !el.disabled && !el.closest('form[hidden]'));
    const scroll = () => { log.scrollTop = log.scrollHeight; };
    scroll();
    function bubble(text, role) {
        const p = document.createElement('p');
        p.className = role;
        p.textContent = text;
        log.append(p);
        scroll();
        return p;
    }
    function suggest(values, previous) {
        const changes = fields().filter(el => Object.hasOwn(values,el.name)
            && el.type !== 'checkbox' && (el.type !== 'radio' || el.value === values[el.name])
            && (el.tagName !== 'SELECT' || Array.from(el.options).some(opt => opt.value === values[el.name]))
            && String(values[el.name]) !== previous[el.name]);
        if (!changes.length) return;
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = 'Préremplir · ' + changes.map(el => values[el.name]).join(' · ');
        button.onclick = () => {
            for (const el of changes) {
                if (el.type === 'radio') el.checked = true;
                else el.value = String(values[el.name]).slice(0,255);
                el.dispatchEvent(new Event('change',{bubbles:true}));
            }
            button.remove();
            feedback.textContent = 'Vérifiez les valeurs proposées avant de continuer.';
            changes.find(el => el.offsetWidth)?.focus();
        };
        log.append(button);
        scroll();
    }
    form.onsubmit = async event => {
        event.preventDefault();
        const question = message.value.trim();
        const submit = form.querySelector('button');
        if (!question || submit.disabled) return;
        log.querySelector('button')?.remove();
        const values = Object.fromEntries(fields().map(el => [el.name,el.type === 'radio' ? '' : el.value]));
        fields().filter(el => el.checked).forEach(el => values[el.name] = el.value);
        const pending = bubble(question,'user');
        feedback.textContent = 'Nanan réfléchit…';
        submit.disabled = true;
        message.readOnly = true;
        try {
            const response = await fetch(form.action, {
                method:'POST', headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':form.elements._token.value},
                body: JSON.stringify({message:question,step:form.dataset.step,fields:values})
            });
            if (!response.ok || response.redirected) throw new Error(String(response.status));
            const result = await response.json();
            bubble(result.texte,'assistant');
            suggest(result.champs,values);
            feedback.textContent = '';
            message.value = '';
        } catch (error) {
            pending.remove();
            feedback.textContent = error.message === '429' ? 'Limite atteinte. Réessayez plus tard.' : 'Nanan est indisponible. Réessayez ou poursuivez avec le formulaire.';
        } finally {
            submit.disabled = false;
            message.readOnly = false;
            message.focus();
        }
    };
})();
