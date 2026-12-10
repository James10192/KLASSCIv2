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
            const sync = () => {
                trigger.disabled = native.matches(':disabled');
                trigger.setAttribute('aria-invalid', String(native.matches('.is-invalid,[aria-invalid=true]')));
                search.hidden = native.options.length <= 8;
                Alpine.$data(root).relireLaValeurNative?.();
            };
            Alpine.mutateDom(() => {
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
            native.addEventListener('invalid',event=>{
                event.preventDefault();
                trigger.setAttribute('aria-invalid','true');
                trigger.focus();
                trigger.scrollIntoView({block:'nearest'});
            });
            root.addEventListener('keydown',event=>{
                if (event.key==='Escape' && Alpine.$data(root).open) {
                    event.stopPropagation();
                    Alpine.$data(root).fermer();
                    trigger.focus();
                }
            },true);
            const data = Alpine.$data(root);
            const destroy = data.destroy?.bind(data);
            data.destroy = () => { observer.disconnect(); destroy?.(); };
            sync();
        };
        const scan = node => {
            if (node.nodeType!==1) return;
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
