/* Adaptateur du x-au-select canonique pour fragments AJAX et champs parents.
 * L'élément select original conserve options, ID, name, événements et validation. */
(() => {
    const init = () => {
        const template = document.getElementById('km-premium-select-template');
        if (!template || !window.Alpine || typeof window.auSelect !== 'function') return;
        const enhance = native => {
            if (native.multiple || native.size > 1 || native.closest('.au-select') || native.classList.contains('select2-hidden-accessible')) return;
            const root = template.content.firstElementChild.cloneNode(true);
            const trigger = root.querySelector('.au-select-trigger');
            const label = native.labels?.[0] || native.parentElement.querySelector('label');
            const name = label?.textContent.trim() || native.getAttribute('aria-label') || native.name || 'Sélectionner';
            trigger.setAttribute('aria-label', name);
            root.querySelector('.au-select-menu').setAttribute('aria-label', name);
            root.querySelector('.au-select-menu').removeAttribute(':aria-label');
            const search = root.querySelector('.au-select-search');
            const placeholder = native.querySelector('option[value=""]');
            if (placeholder) {
                placeholder.dataset.placeholder = '1';
                root.querySelector('.au-select-value').setAttribute('x-text','selectedLabel || '+JSON.stringify(placeholder.textContent.trim()));
            }
            const sync = () => {
                // Le fieldset désactive déjà son bouton descendant. Ne pas
                // figer cet état sur le bouton lors du basculement BTS/LMD.
                trigger.disabled = native.disabled;
                trigger.setAttribute('aria-invalid', String(native.matches('.is-invalid,[aria-invalid=true]')));
                search.hidden = native.options.length <= 8;
                const data = Alpine.$data(root);
                data.relireLaValeurNative?.();
            };
            Alpine.mutateDom(() => {
                // Le fragment et les selects dynamiques ont parfois déjà été
                // parcourus par Alpine. Il faut réinitialiser le noeud d'origine
                // pour enregistrer x-ref dans SON nouveau x-data (sans le cloner).
                Alpine.destroyTree(native);
                native.before(root);
                root.querySelector('select').replaceWith(native);
                native.classList.add('au-select-native');
                native.setAttribute('x-ref','native');
                native.setAttribute('aria-hidden','true');
                native.tabIndex = -1;
                Alpine.initTree(root);
            });
            const observer = new MutationObserver(sync);
            observer.observe(native,{childList:true,subtree:true,attributes:true,attributeFilter:['disabled','class','aria-invalid','selected','value','label']});
            native.addEventListener('km-select:sync',sync);
            native.addEventListener('change', () => {
                if (native.validity.valid) {
                    native.classList.remove('is-invalid');
                    native.removeAttribute('aria-invalid');
                    trigger.removeAttribute('aria-invalid');
                }
            });
            const onLabelClick = event => {
                if (event.target.closest('a,button')) return;
                event.preventDefault();
                if (!trigger.disabled) trigger.focus();
            };
            if (label?.htmlFor === native.id && native.id) label.addEventListener('click', onLabelClick);
            root.querySelector('.au-select-menu').addEventListener('click', event=>{
                if(event.target.closest('.au-select-option')) trigger.focus({preventScroll:true});
            });
            // L'erreur native reste visible sur le vrai contrôle d'interface.
            const feedback=document.createElement('span');
            feedback.className='km-select-feedback';
            feedback.hidden=true;
            feedback.setAttribute('role','alert');
            root.append(feedback);
            native.addEventListener('invalid',event=>{
                event.preventDefault();
                trigger.setAttribute('aria-invalid','true');
                feedback.textContent=native.validationMessage;
                feedback.hidden=false;
                trigger.focus();
                trigger.scrollIntoView({block:'nearest'});
            });
            native.addEventListener('change',()=>{if(native.validity.valid){feedback.hidden=true;feedback.textContent='';}});
            root.addEventListener('keydown',event=>{
                if (event.key==='Escape' && Alpine.$data(root).open) {
                    event.preventDefault();
                    event.stopPropagation();
                    Alpine.$data(root).fermer();
                    trigger.focus();
                }
            },true);
            const data = Alpine.$data(root);
            const destroy = data.destroy?.bind(data);
            data.destroy = () => {
                observer.disconnect();
                label?.removeEventListener('click',onLabelClick);
                destroy?.();
            };
            sync();
        };
        const scan = node => {
            if (node.nodeType!==1 || !node.isConnected || node.closest('.au-select-menu')) return;
            if (node.matches('select')) enhance(node);
            node.querySelectorAll('select').forEach(enhance);
        };
        document.querySelectorAll('#quick-edit-form-host, #classeSelectorModal').forEach(root=>{
            scan(root);
            const observer = new MutationObserver(records=>{
                for (const record of records) for (const node of record.addedNodes) {
                    if (node.nodeType===1 && !node.matches('option,optgroup')) scan(node);
                }
            });
            observer.observe(root,{childList:true,subtree:true});
            root.closest('.modal')?.addEventListener('hide.bs.modal',()=>{
                root.querySelectorAll('.km-premium-select').forEach(picker=>{
                    const data=Alpine.$data(picker);
                    if(data.open) data.fermer();
                });
            });
        });
    };
    document.addEventListener('alpine:initialized',init,{once:true});
})();
