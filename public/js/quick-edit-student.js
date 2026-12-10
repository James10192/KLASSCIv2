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
    const dirtyForms = new Set();
    const savedForms = new Set();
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
        dirtyForms.clear(); savedForms.clear(); dirty = false;
    }
    function markDirty(event) {
        if (!host.querySelector('[data-quick-edit-form]') || saving) return;
        const target = event?.target;
        if (target?.closest('.au-select-search')) return;
        const parentAction = target?.closest('#add-new-parent,.remove-parent,.add-existing-parent-btn,#generateMatriculeBtn');
        const form = target?.closest('form') || (parentAction ? host.querySelector('#editEtudiantForm') : null);
        if (!form || savedForms.has(form)) return;
        dirtyForms.add(form); dirty = true;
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
            if (e.target.closest('#add-new-parent,.remove-parent,.add-existing-parent-btn,#generateMatriculeBtn')) markDirty(e);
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
    async function history(message='') {
        clear(); setSection('inscriptions'); activeUrl = null; notify(message); loading();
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
                const heading = document.createElement('div'); heading.className='eqe-history-heading';
                const icon = document.createElement('span'); icon.className='eqe-history-icon'; icon.setAttribute('aria-hidden','true');
                const glyph = document.createElement('i'); glyph.className='fas fa-graduation-cap'; icon.append(glyph);
                const identity = document.createElement('div'); identity.className='eqe-history-identity';
                const year = document.createElement('span'); year.className='eqe-history-year'; year.textContent=[item.annee,item.is_current_year?'Année courante':null].filter(Boolean).join(' · ');
                const name = document.createElement('strong'); name.textContent=item.classe || 'Classe non renseignée';
                identity.append(year,name); heading.append(icon,identity);
                if (item.status) {
                    const state=document.createElement('span'); state.className='eqe-history-state'; state.dataset.status=item.status;
                    state.textContent=({active:'Active',en_attente:'En attente','annulée':'Annulée','terminée':'Terminée'})[item.status] || item.status;
                    heading.append(state);
                }
                const meta = document.createElement('dl'); meta.className='eqe-history-details';
                for(const [label,value] of [['Filière',item.filiere],['Niveau',item.niveau],['Affectation',item.affectation_status],['Type',item.type],['Date',item.date_label],['Étape',item.workflow_step]]) {
                    if (!value) continue;
                    const entry=document.createElement('div'); const term=document.createElement('dt'); const detail=document.createElement('dd');
                    term.textContent=label; detail.textContent=value; entry.append(term,detail); meta.append(entry);
                }
                const actions = document.createElement('div'); actions.className='eqe-history-actions';
                const link = document.createElement('a'); link.className='btn btn-outline-primary'; link.href='/esbtp/inscriptions/'+encodeURIComponent(item.id); link.textContent='Voir la fiche'; link.target='_blank'; link.rel='noopener';
                actions.append(link);
                if (item.edit_url && item.status !== 'terminée') {
                    const edit = document.createElement('button'); edit.type='button'; edit.className='btn btn-primary'; edit.textContent='Modifier';
                    edit.addEventListener('click',()=>transition(()=>loadForm(item.edit_url,'inscriptions'))); actions.append(edit);
                }
                article.append(heading); if(meta.childElementCount) article.append(meta); article.append(actions); list.append(article);
            }
            if (!list.childElementCount) list.textContent='Aucune inscription disponible.';
            host.replaceChildren(list);
        } catch (error) {
            if (controller.signal.aborted || request !== controller) return;
            errorView('Impossible de charger les inscriptions.',()=>history());
        }
    }
    async function submit(form, override) {
        if (saving || (form && savedForms.has(form))) return;
        saving = true; save.disabled = true; discard.disabled = true;
        const buttons = form ? [...form.querySelectorAll('button[type=submit]')] : [];
        const data = override?.data || new FormData(form);
        data.set('quick_edit','1');
        buttons.forEach(button=>button.disabled=true);
        host.inert = true;
        notify('Enregistrement…');
        try {
            const response = await fetch(urlFor(override?.url || form.action),{method:'POST',headers,body:data,credentials:'same-origin',redirect:'error'});
            const json = await response.json();
            if (!response.ok || json.success !== true) {
                const errors = Object.values(json.errors || {}).flat().join(' ');
                if (form) {
                    form.querySelectorAll('[data-quick-invalid]').forEach(field=>{field.removeAttribute('data-quick-invalid');field.removeAttribute('aria-invalid');field.classList.remove('is-invalid');});
                    Object.keys(json.errors || {}).forEach(name=>{
                        const field = [...form.elements].find(el=>el.name===name);
                        if (field) { field.setAttribute('data-quick-invalid',''); field.setAttribute('aria-invalid','true'); field.classList.add('is-invalid'); }
                    });
                }
                notify(errors || json.message || 'Enregistrement impossible.',true);
                return;
            }
            if (form) dirtyForms.delete(form);
            dirty = dirtyForms.size > 0; pending = null; discard.hidden = !dirty;
            if (document.querySelector('.eim-screen')?.getClientRects().length) window.dispatchEvent(new CustomEvent('quick-edit-saved'));
            else if (typeof window.fetchResultsGlobal === 'function') window.fetchResultsGlobal(location.href,{pushState:false});
            const message = json.message || 'Modifications enregistrées.';
            if (dirty) {
                if (form) { savedForms.add(form); form.inert = true; }
                notify(message + ' Un autre formulaire contient des modifications non enregistrées.');
            } else if (section === 'inscriptions') {
                await history(message);
            } else {
                await loadForm(activeUrl,section,message);
            }
        } catch (error) {
            notify('Réponse non confirmée. Vérifiez la fiche avant de renvoyer une modification.',true);
        } finally {
            saving = false; host.inert = false; save.disabled = false; discard.disabled = false;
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
        if (e.target.closest('[data-quick-cancel]')) transition(()=>history());
        const studentLink = e.target.closest('[data-quick-student]');
        if (studentLink && student) {
            e.preventDefault();
            transition(()=>loadForm(student.edit_url,'student'));
        }
    });
    save.addEventListener('click',()=>{
        const form = [...dirtyForms].find(item => item.isConnected && !savedForms.has(item)) || host.querySelector('#editEtudiantForm,form[data-places-info-target]');
        if (form && !savedForms.has(form)) form.requestSubmit();
    });
    discard.addEventListener('click',()=>{
        const next = pending;
        dirtyForms.clear(); dirty=false; pending=null;
        if (next) next(); else if(activeUrl) loadForm(activeUrl,section);
    });
    fullPage.addEventListener('click', e => {
        if (saving || dirty) { e.preventDefault(); if (!saving) transition(()=>location.assign(fullPage.href)); }
    });
    modal.querySelectorAll('[data-quick-section]').forEach(button=>button.addEventListener('click',()=>{
        transition(button.dataset.quickSection==='student'?()=>loadForm(student.edit_url,'student'):()=>history());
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
                document.getElementById('etudiantEditModalLabel').textContent=student.name || 'Modifier l’étudiant';
                document.getElementById('quick-edit-identity').textContent=[student.matricule,'Édition rapide'].filter(Boolean).join(' · ');
                instance.show(); loadForm(student.edit_url,'student');
            });
        } catch (error) { console.error('Ouverture édition rapide impossible',error); }
    });
});
