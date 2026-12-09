/* Une seule instance de formulaire canonique, chargée au besoin. */
document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('etudiantEditModal');
    if (!modal) return;
    const host = document.getElementById('quick-edit-form-host');
    const status = document.getElementById('quick-edit-status');
    const save = document.getElementById('quick-edit-save');
    const discard = document.getElementById('quick-edit-discard');
    const fullPage = document.getElementById('quick-edit-full-page');
    const instance = bootstrap.Modal.getOrCreateInstance(modal);
    let student, activeUrl, section, request, saving = false, dirty = false, trigger, pending;
    const headers = {'X-Requested-With':'XMLHttpRequest','Accept':'application/json'};
    const notify = (message='', error=false) => {
        status.textContent = message; status.hidden = !message; status.classList.toggle('is-error', error);
    };
    function urlFor(value, fragment=false) {
        const url = new URL(value, location.href);
        if (url.origin !== location.origin) throw new Error('Adresse non autorisée');
        url.searchParams.delete('embedded'); url.searchParams.delete('fragment');
        if (fragment) url.searchParams.set('fragment','1');
        return url;
    }
    function clear() {
        request?.abort();
        request = null;
        const root = host.querySelector('[data-quick-edit-form]');
        if (root) root.dispatchEvent(new Event('quick-edit:dispose'));
        if (window.Alpine?.destroyTree) window.Alpine.destroyTree(host);
        host.replaceChildren();
        save.hidden = true; fullPage.hidden = true; discard.hidden = true;
        dirty = false;
    }
    function markDirty() {
        if (!host.querySelector('[data-quick-edit-form]') || saving) return;
        dirty = true;
        discard.hidden = false;
    }
    function transition(next) {
        if (saving) return;
        if (dirty) {
            pending = next; discard.hidden = false;
            notify('Des modifications ne sont pas enregistrées. Enregistrez-les ou choisissez Abandonner.', true);
            return;
        }
        pending = null; next();
    }
    function setSection(name) {
        section = name;
        modal.querySelectorAll('[data-quick-section]').forEach(button => {
            const selected = button.dataset.quickSection === name;
            button.classList.toggle('active',selected); button.setAttribute('aria-pressed',String(selected));
        });
    }
    function loading() {
        const node = document.createElement('p');
        node.className = 'text-muted py-4 text-center'; node.setAttribute('role','status');
        node.textContent = 'Chargement…'; host.append(node);
    }
    function errorView(message, retry) {
        host.replaceChildren();
        const text = document.createElement('p'); text.textContent = message;
        const button = document.createElement('button'); button.type='button'; button.className='btn btn-outline-primary'; button.textContent='Réessayer';
        button.addEventListener('click',retry,{once:true}); host.append(text,button);
    }
    function mount(html) {
        const tpl = document.createElement('template'); tpl.innerHTML = html;
        if (!tpl.content.querySelector('[data-quick-edit-form]') || tpl.content.querySelector('iframe,html,head,body,script[src]')) throw new Error('Formulaire indisponible');
        // Même mécanisme que les modals de classes : scripts Blade de notre endpoint, pas eval.
        const inject = () => {
            host.replaceChildren(tpl.content);
            host.querySelectorAll('script').forEach(old => {
                const script = document.createElement('script');
                script.textContent = old.textContent;
                old.replaceWith(script);
            });
        };
        if (window.Alpine?.mutateDom) { window.Alpine.mutateDom(inject); window.Alpine.initTree(host); }
        else inject();
        const root = host.querySelector('[data-quick-edit-form]');
        root.addEventListener('change',markDirty);
        root.addEventListener('input',markDirty);
        if (window.jQuery) jQuery(root).on('change','input,select,textarea',markDirty);
        root.addEventListener('click', e => {
            if (e.target.closest('#add-new-parent,.remove-parent,.add-existing-parent-btn,#generateMatriculeBtn')) markDirty();
        });
        save.hidden = !root.querySelector('form button[type=submit]');
    }
    async function loadForm(url, name, message='') {
        clear(); setSection(name); activeUrl = url;
        fullPage.href = urlFor(url).href; fullPage.hidden = false;
        notify(message); loading();
        const controller = new AbortController(); request = controller;
        try {
            const response = await fetch(urlFor(url,true), {headers:{'X-Requested-With':'XMLHttpRequest','Accept':'text/html'},signal:controller.signal,credentials:'same-origin',redirect:'error'});
            if (!response.ok) throw new Error('HTTP '+response.status);
            const html = await response.text();
            if (request !== controller) return;
            mount(html);
            modal.querySelector('.modal-body').scrollTop = 0;
        } catch (error) {
            if (controller.signal.aborted || request !== controller) return;
            errorView('Impossible de charger ce formulaire. Vous pouvez ouvrir la page complète.',()=>loadForm(url,name));
        }
    }
    async function history() {
        clear(); setSection('inscriptions'); activeUrl = null; notify(); loading();
        const controller = new AbortController(); request = controller;
        try {
            const response = await fetch('/esbtp/etudiants/'+encodeURIComponent(student.id)+'/all-inscriptions',{headers,signal:controller.signal,credentials:'same-origin'});
            if (!response.ok) throw new Error('HTTP '+response.status);
            const data = await response.json();
            if (request !== controller) return;
            if (!data.success) throw new Error('Historique indisponible');
            const list = document.createElement('div'); list.className='eqe-history';
            for (const item of data.inscriptions || []) {
                const article = document.createElement('article');
                const name = document.createElement('strong'); name.textContent = [item.annee,item.classe].filter(Boolean).join(' — ');
                const meta = document.createElement('p'); meta.textContent = [item.filiere,item.niveau,item.status,item.affectation_status,item.type,item.date_label,item.workflow_step,item.is_current_year?'Année courante':null].filter(Boolean).join(' · ');
                const actions = document.createElement('div'); actions.className='eqe-history-actions';
                const link = document.createElement('a'); link.className='btn btn-outline-primary'; link.href='/esbtp/inscriptions/'+encodeURIComponent(item.id); link.textContent='Voir la fiche';
                actions.append(link);
                if (item.edit_url && item.status !== 'terminée') {
                    const edit = document.createElement('button'); edit.type='button'; edit.className='btn btn-primary'; edit.textContent='Modifier';
                    edit.addEventListener('click',()=>transition(()=>loadForm(item.edit_url,'inscriptions'))); actions.append(edit);
                }
                article.append(name,meta,actions); list.append(article);
            }
            if (!list.childElementCount) list.textContent='Aucune inscription disponible.';
            host.replaceChildren(list);
        } catch (error) {
            if (controller.signal.aborted || request !== controller) return;
            errorView('Impossible de charger les inscriptions.',history);
        }
    }
    async function submit(form, override) {
        if (saving) return;
        saving = true; save.disabled = true; discard.disabled = true;
        const buttons = form ? [...form.querySelectorAll('button[type=submit]')] : [];
        const data = override?.data || new FormData(form);
        data.set('quick_edit','1');
        buttons.forEach(button=>button.disabled=true);
        notify('Enregistrement…');
        try {
            const response = await fetch(urlFor(override?.url || form.action),{method:'POST',headers,body:data,credentials:'same-origin',redirect:'error'});
            const json = await response.json();
            if (!response.ok || json.success !== true) {
                const errors = Object.values(json.errors || {}).flat().join(' ');
                notify(errors || json.message || 'Enregistrement impossible.',true);
                return;
            }
            dirty = false; pending = null; discard.hidden = true;
            if (document.querySelector('.eim-screen')?.getClientRects().length) window.dispatchEvent(new CustomEvent('quick-edit-saved'));
            else if (typeof window.fetchResultsGlobal === 'function') window.fetchResultsGlobal(location.href,{pushState:false});
            await loadForm(activeUrl,section,json.message || 'Modifications enregistrées.');
        } catch (error) {
            notify('Réponse non confirmée. Vérifiez la fiche avant de renvoyer une modification.',true);
        } finally {
            saving = false; save.disabled = false; discard.disabled = false;
            buttons.forEach(button=>button.disabled=false);
        }
    }
    host.addEventListener('submit', e => {
        if (!e.target.matches('form') || !e.target.closest('[data-quick-edit-form]')) return;
        e.preventDefault(); e.stopPropagation();
        submit(e.target);
    },true);
    host.addEventListener('quick-edit:delete-accessibility', e => {
        if (dirty) { notify('Enregistrez ou abandonnez les modifications avant de supprimer le profil.',true); return; }
        const data = new FormData(); data.set('_token',e.detail.token); data.set('_method','DELETE');
        submit(null,{url:e.detail.url,data});
    });
    host.addEventListener('click',e=>{
        if (e.target.closest('[data-quick-cancel]')) transition(history);
    });
    save.addEventListener('click',()=>{
        const form = host.querySelector('#editEtudiantForm,form[data-places-info-target]');
        form?.requestSubmit();
    });
    discard.addEventListener('click',()=>{
        const next = pending;
        dirty=false; pending=null;
        if (next) next(); else if(activeUrl) loadForm(activeUrl,section);
    });
    modal.querySelectorAll('[data-quick-section]').forEach(button=>button.addEventListener('click',()=>{
        transition(button.dataset.quickSection==='student'?()=>loadForm(student.edit_url,'student'):history);
    }));
    modal.addEventListener('hide.bs.modal', e=>{
        if (saving) { e.preventDefault(); return; }
        if (dirty) { e.preventDefault(); transition(()=>instance.hide()); }
    });
    modal.addEventListener('hidden.bs.modal',()=>{
        clear(); student=null; activeUrl=null; pending=null; notify(); trigger?.focus();
    });
    document.addEventListener('click',e=>{
        const button=e.target.closest('.btn-open-edit-modal');
        if (!button) return;
        e.preventDefault();
        try {
            const payload=JSON.parse(button.getAttribute('data-student'));
            if (!payload.id || !payload.edit_url) return;
            transition(()=>{
                student=payload; trigger=button;
                document.getElementById('etudiantEditModalLabel').textContent='Modifier '+(student.name || 'l’étudiant')+(student.matricule?' · '+student.matricule:'');
                instance.show(); loadForm(student.edit_url,'student');
            });
        } catch (error) { console.error('Ouverture édition rapide impossible',error); }
    });
});
