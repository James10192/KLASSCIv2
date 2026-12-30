(()=>{'use strict';let activeFilter='all',busyPaymentId=null;const csrf=()=>document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')||'';function notify(message,type='success'){if(typeof window.showToast==='function'){window.showToast(message,type);return}console[type==='error'?'error':'info'](message)}function paymentNodes(id){return Array.from(document.querySelectorAll('[data-paiement-id="'+id+'"]'))}function setLoading(id,loading){paymentNodes(id).forEach(node=>{node.classList.toggle('is-loading',!!loading);node.querySelectorAll('[data-payment-actions]').forEach(actions=>actions.classList.toggle('is-loading',!!loading));node.querySelectorAll('.js-paiement-valider-inline').forEach(button=>{button.disabled=!!loading;button.setAttribute('aria-busy',loading?'true':'false')})})}function triggerHighlight(id){paymentNodes(id).forEach(node=>{node.classList.remove('ips-payment-row-flash');node.querySelectorAll('.ips-payment-row-highlight').forEach(el=>el.remove());void node.offsetWidth;node.classList.add('ips-payment-row-flash');const light=document.createElement('span');light.className='ips-payment-row-highlight';node.appendChild(light);requestAnimationFrame(()=>light.classList.add('animate'));window.setTimeout(()=>{light.remove();node.classList.remove('ips-payment-row-flash')},1500)})}function filterMatches(node,filter){return filter==='all'||node.dataset.paymentStatus===filter}function applyFilter({keepVisibleId=null}={}){document.querySelectorAll('[data-payment-filter]').forEach(button=>button.classList.toggle('is-active',button.dataset.paymentFilter===activeFilter));document.querySelectorAll('#inscription-payments-section [data-payment-status]').forEach(node=>{const keep=keepVisibleId&&String(node.dataset.paiementId)===String(keepVisibleId);node.classList.toggle('ips-payment-hidden',!keep&&!filterMatches(node,activeFilter))})}async function refreshFinancialFragments(validatedId){const response=await fetch(window.location.href,{headers:{'X-Requested-With':'XMLHttpRequest','Accept':'text/html','Cache-Control':'no-cache'},credentials:'same-origin'});if(!response.ok)throw new Error('Le paiement est validé, mais la fiche n’a pas pu être actualisée.');const html=await response.text(),doc=new DOMParser().parseFromString(html,'text/html');['inscription-financial-section','inscription-payments-section','inscription-bilan-annuel','rbt-historique'].forEach(id=>{const current=document.getElementById(id),fresh=doc.getElementById(id);if(current&&fresh)current.replaceWith(fresh)});if(!validatedId){applyFilter();return}applyFilter({keepVisibleId:validatedId});triggerHighlight(validatedId);if(activeFilter==='en_attente')window.setTimeout(()=>{paymentNodes(validatedId).forEach(node=>node.classList.add('ips-payment-fade-out'));window.setTimeout(()=>applyFilter(),220)},1050)}window.actualiserApresRemboursement=()=>refreshFinancialFragments(null);async function validatePayment(button){const id=button.dataset.paiementId,url=button.dataset.actionUrl;if(!id||!url||busyPaymentId)return;busyPaymentId=id;setLoading(id,true);try{const response=await fetch(url,{method:'POST',headers:{'X-CSRF-TOKEN':csrf(),'X-Requested-With':'XMLHttpRequest','Accept':'application/json'},credentials:'same-origin'}),data=await response.json().catch(()=>({}));if(!response.ok||!data.success)throw new Error(data.message||'Validation impossible.');await refreshFinancialFragments(id);notify(data.message||'Paiement validé avec succès.','success')}catch(error){setLoading(id,false);notify(error?.message||'Erreur lors de la validation du paiement.','error')}finally{busyPaymentId=null}}function scrollToPending(trigger){activeFilter='en_attente';applyFilter();const section=document.getElementById('inscription-payments-section');if(!section)return;const categoryId=trigger.dataset.categoryId,reliquatId=trigger.dataset.reliquatId,candidates=Array.from(section.querySelectorAll('[data-payment-status="en_attente"]')),target=candidates.find(node=>{if(categoryId){const ids=String(node.dataset.categoryIds||'').split(',').filter(Boolean);return ids.includes(String(categoryId))}if(reliquatId)return String(node.dataset.reliquatId||'')===String(reliquatId);return true})||candidates[0];section.scrollIntoView({behavior:'smooth',block:'start'});if(target)window.setTimeout(()=>triggerHighlight(target.dataset.paiementId),380)}document.addEventListener('click',event=>{const validate=event.target.closest('.js-paiement-valider-inline');if(validate){event.preventDefault();validatePayment(validate);return}const filter=event.target.closest('[data-payment-filter]');if(filter){event.preventDefault();activeFilter=filter.dataset.paymentFilter||'all';applyFilter();return}const pending=event.target.closest('.js-scroll-pending-payments');if(pending){event.preventDefault();scrollToPending(pending)}});document.addEventListener('DOMContentLoaded',()=>applyFilter())
// Paiement depuis la fiche. Le formulaire HTML reste le repli sans JavaScript.
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('paymentForm');
    if (!form || !window.iiCorpsFormulaireInscription) return;
    const modal = form.closest('.modal');
    const submit = form.querySelector('button[type="submit"]');
    const feedback = form.querySelector('[data-payment-result]');
    if (!modal || !submit || !feedback) return;

    let pending = false;
    let uncertain = false;
    function display(message, type) {
        feedback.textContent = message;
        feedback.className = 'alert alert-' + type;
        feedback.focus();
    }

    modal.addEventListener('hide.bs.modal', event => {
        if (pending) event.preventDefault();
    });
    modal.addEventListener('hidden.bs.modal', () => {
        if (uncertain) return;
        if (submit.disabled) {
            form.reset();
            form.querySelectorAll('[data-payment-locked]').forEach(field => {
                field.disabled = false;
                delete field.dataset.paymentLocked;
            });
        }
        submit.disabled = false;
        feedback.className = 'd-none';
    });

    document.addEventListener('submit', async event => {
        if (event.target !== form) return;
        if (event.defaultPrevented) return;
        event.preventDefault();
        if (pending || uncertain || submit.disabled) return;
        pending = true;
        submit.disabled = true;
        form.setAttribute('aria-busy', 'true');
        display('Enregistrement en cours…', 'info');
        try {
            const payload = window.iiCorpsFormulaireInscription(form);
            form.querySelectorAll('input:enabled, select:enabled, textarea:enabled').forEach(field => {
                field.dataset.paymentLocked = '1';
                field.disabled = true;
            });
            const response = await fetch(form.action, {
                method: 'POST',
                body: payload.body,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...payload.headers },
                credentials: 'same-origin',
                signal: AbortSignal.timeout(45000)
            });
            const data = await response.json();
            if ([403, 422].includes(response.status)) {
                const errors = Object.values(data.errors || {}).flat();
                display(errors.join(' ') || data.message || 'Paiement refusé. Vérifiez les champs.', 'danger');
                form.querySelectorAll('[data-payment-locked]').forEach(field => {
                    field.disabled = false;
                    delete field.dataset.paymentLocked;
                });
                submit.disabled = false;
                return;
            }
            if (!data.paiement_id || !['validé', 'en_attente'].includes(data.paiement_status)) {
                throw new Error('Confirmation absente');
            }
            const type = data.success && !data.duplicate && data.paiement_status === 'validé' ? 'success' : 'warning';
            display(data.message, type);
            try {
                await refreshFinancialFragments(data.paiement_id);
            } catch {
                display(data.message + ' Actualisation de la fiche impossible. Vérifiez l’historique avant toute nouvelle saisie.', 'warning');
            }
        } catch {
            uncertain = true;
            display('Résultat non confirmé. Vérifiez l’historique des paiements avant de ressaisir ce versement.', 'warning');
        } finally {
            pending = false;
            form.removeAttribute('aria-busy');
        }
    });
});
})();
