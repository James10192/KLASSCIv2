@push('scripts')
<script>
(() => {
    const form = document.getElementById('depot-pv');
    const etat = document.getElementById('depot-etat');
    const lien = document.querySelector('[data-registre-preuve]');
    if (!form || !etat || !lien || !window.fetch) return;
    const action = form.querySelector('button');
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (action.disabled) return;
        action.disabled = true;
        etat.textContent = 'Dépôt du procès-verbal en cours…';
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: new FormData(form),
                headers: {Accept:'application/json', 'X-Requested-With':'XMLHttpRequest'},
            });
            const data = await response.json();
            if (!response.ok || response.redirected || !data.message) {
                if (data.errors?.preuve?.[0]) {
                    etat.textContent = data.errors.preuve[0];
                    return;
                }
                throw new Error();
            }
            form.remove();
            lien.hidden = false;
            document.querySelector('[data-pv-statut]').textContent = 'PV signé déposé';
            etat.textContent = data.message;
            lien.focus();
            form.ownerDocument.dispatchEvent(new CustomEvent('diplomes:pv-depose'));
        } catch {
            etat.textContent = 'Dépôt non confirmé. Vérifiez la session avant de réessayer.';
        } finally {
            action.disabled = false;
        }
    });
})();
</script>
@endpush
