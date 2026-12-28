(() => {
    const root = document.getElementById('ob-academique');
    if (!root) return;
    const form = root.querySelector('#ob-structure');
    const review = root.querySelector('[data-review]');
    const error = root.querySelector('#ob-erreur');
    const screens = Array.from(form.querySelectorAll('fieldset'));
    const back = form.querySelector('[data-back]');
    const next = form.querySelector('[data-next]');
    const preview = form.querySelector('[data-preview]');
    const specialty = form.elements.specialisation;
    let current = 0;
    let pending = false;

    function show(index, focus = true) {
        current = index;
        screens.forEach((field, i) => { field.hidden = i !== index; });
        back.hidden = index === 0;
        next.hidden = index === screens.length - 1;
        preview.hidden = !next.hidden;
        if (focus) screens[index].querySelector('input,select').focus();
    }

    function updateSpecialty() {
        const area = form.querySelector('#ob-parcours');
        area.hidden = !specialty.checked;
        area.querySelectorAll('input').forEach(input => {
            input.disabled = !specialty.checked;
            input.required = specialty.checked;
        });
    }
    if (specialty) {
        updateSpecialty();
        specialty.addEventListener('change', updateSpecialty);
    }

    function advance() {
        if (Array.from(screens[current].elements).every(input => input.reportValidity())) show(current + 1);
    }
    next.addEventListener('click', advance);
    back.addEventListener('click', () => show(current - 1));
    review.addEventListener('click', event => {
        if (!event.target.closest('[data-correct]')) return;
        event.preventDefault();
        review.replaceChildren();
        form.hidden = false;
        show(0);
    });
    const firstIncomplete = screens.findIndex(field => Array.from(field.elements).some(input => !input.validity.valid));
    show(firstIncomplete === -1 ? screens.length - 1 : firstIncomplete, false);
    form.noValidate = true;
    form.addEventListener('submit', async event => {
        if (event.submitter?.formNoValidate && !pending) return;
        event.preventDefault();
        if (pending) return;
        if (!next.hidden) return advance();
        const missing = screens.findIndex(field => Array.from(field.elements).some(input => !input.validity.valid));
        if (missing !== -1) {
            show(missing);
            form.reportValidity();
            return;
        }
        error.hidden = true;
        pending = true;
        const data = new FormData(form);
        form.querySelectorAll('button,fieldset').forEach(el => { el.disabled = true; });
        let invalidField;
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: data,
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
            });
            if (response.status === 422) {
                const messages = (await response.json()).errors;
                invalidField = form.elements.namedItem(Object.keys(messages)[0]);
                throw new Error(Object.values(messages).flat().join(' '));
            }
            if (response.status === 403) throw new Error('Vos droits ne permettent pas cette opération.');
            if (!response.ok || response.redirected) throw new Error('Impossible d’afficher le récapitulatif. Vérifiez votre connexion et réessayez.');
            review.innerHTML = await response.text();
            form.hidden = true;
            review.querySelector('h2')?.focus();
        } catch (err) {
            error.textContent = err instanceof TypeError ? 'Connexion interrompue. Réessayez.' : err.message;
            error.hidden = false;
        } finally {
            form.querySelectorAll('button,fieldset').forEach(el => { el.disabled = false; });
            pending = false;
            if (invalidField) {
                const index = screens.indexOf(invalidField.closest('fieldset'));
                if (index !== -1) show(index, false);
                invalidField.focus();
            }
        }
    });
})();
