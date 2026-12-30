function departementsLmd(initial, routes) {
    const fold = text => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    const key = rule => rule.type + '-' + rule.id;
    let saved, pending, requestId = 0;
    return {
        state: initial, current: 0, dirty: false, busy: false, error: '', message: '',
        usages: {jurys:'Jurys', resultats:'Résultats', statistiques:'Statistiques', pedagogie:'Pédagogie'},
        query:'', person:'', people:[], lookup:'', openKeys:[], rows:[], counts:[], outside:[],
        review:null, discardYear:null, originSearch:'', unresolved:false, issueSearch:'', conflicts:[],
        get diagnosticResume() {
            const {total, classes} = this.state.diagnostic;
            return total + (total === 1 ? ' inscription active' : ' inscriptions actives')
                + ' en ' + this.year + ' · ' + classes.length + (classes.length === 1 ? ' classe' : ' classes');
        },
        get issues() {
            const term=fold(this.issueSearch);
            return term ? this.outside.filter(c=>fold(c.nom+' '+(c.parcours || '')).includes(term)) : this.outside;
        },
        get missingOwner() {
            return this.list.findIndex(d=>!d.archive && !d.responsables.some(p=>p.usages.includes('jurys')));
        },
        get incomplete() {
            return this.list.findIndex(d=>!d.nom.trim() || !d.code.trim());
        },
        get unassigned() { return this.outside.length - this.state.sans_parcours.length; },
        get changeTotals() {
            const counts=new Map();
            for (const c of this.review?.changements || []) counts.set(c.action,(counts.get(c.action)||0)+1);
            return Array.from(counts,([action,n])=>({action,n}));
        },
        jump(ref, index=this.current) {
            if (this.busy) return;
            if (index!==this.current && index>=0) this.select(index);
            this.$nextTick(()=>{
                const el=this.$refs[ref];
                if (!el) return;
                if (el.tagName==='DETAILS') {
                    el.open=true;
                    el.querySelector('summary').focus();
                } else el.focus();
                el.scrollIntoView({block:'center'});
            });
        },
        inspectPath(c) {
            if (!this.rights.manage || this.busy || !c.path || !this.item || this.item.archive) return;
            this.query='';
            this.unresolved=false;
            this.openKeys=[...c.parents];
            this.$nextTick(()=>{
                const el=this.$refs.tree.querySelector('[data-path="'+c.path+'"]');
                el?.focus();
                el?.scrollIntoView({block:'center'});
            });
        },
        clearFilters() { this.unresolved=false; this.query=''; this.jump('formation'); },
        init() { this.load(initial); },
        get rights() { return this.state.droits; },
        get list() { return this.state.departements; },
        get item() { return this.list[this.current]; },
        get year() { return this.state.annees.find(a => a.id == this.state.annee)?.nom || 'Aucune année'; },
        get attached() { return this.counts.reduce((sum,c)=>sum+c.classes,0); },
        get origins() { return (this.state.origines || []).filter(o=>fold(o.nom).includes(fold(this.originSearch))); },
        get active() { return this.list.filter(d => !d.archive).length; },
        get visible() {
            const search = fold(this.query);
            if (!search && !this.unresolved) {
                const open=new Set(this.openKeys);
                return this.rows.filter(r=>r.parents.every(k=>open.has(k)));
            }
            const hits = new Set();
            for (const r of this.rows) if (r.search.includes(search)
                && (!this.unresolved || r.conflict || (r.type==='parcours' && r.owner<0))) {
                hits.add(r.key);
                r.parents.forEach(k => hits.add(k));
            }
            return this.rows.filter(r => hits.has(r.key));
        },
        load(data, current=0) {
            saved = JSON.stringify(data);
            this.state = data;
            this.dirty = false;
            this.error = '';

            this.issueSearch = '';
            this.openKeys = [];
            this.select(Math.min(current, Math.max(0, this.list.length - 1)));
        },
        select(index) {
            this.current = index;
            this.query = '';
            this.unresolved = false;
            this.originSearch = '';
            this.clearLookup();
            this.compute();
        },
        compute() {
            const counts = this.list.map(() => ({parcours:0, classes:0}));
            const outside = [...this.state.sans_parcours];
            const maps = this.list.map(d => new Map(d.regles.map(r => [key(r), r.exclure])));
            const assignments = new Map((this.state.rattachements || []).map(x => [x.classe_id,x.departement_id]));
            const readOnly = !this.rights.assign && !this.rights.manage;
            const rows = [], conflicts=[];
            const departments = this.list.map(d=>({archive:d.archive,nom:d.nom,id:d.id}));
            const visit = (type, obj, parents=[], path='') => {
                const id = key({type, id:obj.id});
                const keys = [...parents,id];
                const mine = maps[this.current];
                const direct=[];
                const own = mine?.get(id);
                let owner = -1, depth = -1, conflict = false;
                maps.forEach((rules,i) => {
                    if (departments[i].archive) return;
                    if (rules.get(id)===false) direct.push(departments[i].nom || 'Département n° '+(i+1));
                    for (let n=parents.length; n>=0; n--) {
                        if (!rules.has(keys[n])) continue;
                        if (!rules.get(keys[n]) && n>=depth) {
                            conflict = depth===n;
                            owner = i;
                            depth = n;
                        }
                        break;
                    }
                });
                if (direct.length>1) conflicts.push({key:id,nom:obj.nom,names:direct.join(' · '),path:id,parents});
                const classes = obj.classes || [];
                if (readOnly && classes.length) owner=departments.findIndex(d=>d.id===assignments.get(classes[0].id));
                const search = path+' '+fold(obj.nom);
                const row = {key:id, type, id:obj.id, nom:obj.nom, parents, own, owner,
                    conflict, children:0, matched:0, total:0, classes,
                    search: search+' '+classes.map(c => fold(c.nom)).join(' ')};
                rows.push(row);
                if (type==='parcours') {
                    if (owner < 0 || conflict) {
                        for (const c of classes) outside.push({...c,path:id,parents,parcours:obj.nom,conflict});
                    }
                    else {
                        counts[owner].parcours++;
                        counts[owner].classes += classes.length;
                    }
                    row.total = 1;
                    row.matched = +(owner===this.current && !conflict);
                } else {
                    const items = type==='domaine' ? obj.mentions : obj.parcours;
                    row.children = items.length;
                    for (const child of items) {
                        const sub = visit(type==='domaine'?'mention':'parcours', child, keys, search);
                        row.total += sub.total;
                        row.matched += sub.matched;
                    }
                }
                row.checked = own===false || owner===this.current && !conflict;
                if ((readOnly || obj.id===null) && row.matched === row.total && row.total) row.checked=true;
                row.partial = row.total>0 && (row.checked ? row.matched<row.total : row.matched>0);
                row.detail = obj.id===null ? 'Dossier de regroupement' : readOnly && type!=='parcours' ? 'Périmètre visible' : conflict ? 'Conflit de rattachement' : own===true ? 'Exclu ici'
                    : own===false ? 'Direct' : owner===this.current ? (readOnly?'Rattaché':'Hérité')
                    : owner>=0 ? departments[owner].nom : 'À rattacher';
                return row;
            };
            for (const d of this.state.domaines) visit('domaine',d);
            this.rows = rows;
            this.counts = counts;
            if (outside.length<=6) this.issueSearch='';
            this.outside = outside;
            this.conflicts = conflicts;
        },
        toggle(row, reset=false) {
            if (row.id===null) return;
            const rules = this.item.regles.filter(r => key(r)!==row.key);
            if (!reset) rules.push({type:row.type, id:row.id, exclure:row.checked});
            this.item.regles = rules;
            if (!reset && !row.checked && row.children && !this.openKeys.includes(row.key)) this.openKeys.push(row.key);
            this.touch(true);
        },
        expand(k) {
            this.openKeys = this.openKeys.includes(k) ? this.openKeys.filter(v=>v!==k) : [...this.openKeys,k];
        },
        touch(recompute=false) {
            this.dirty=true;
            this.message='';
            if (recompute) this.compute();
        },
        create() {
            this.list.push({id:null, nom:'', code:'', archive:false, regles:[], responsables:[]});
            this.select(this.list.length-1);
            this.touch();
            this.$nextTick(()=>this.$refs.name.focus());
        },
        clearLookup() { requestId++; this.person=''; this.people=[]; this.lookup=''; },
        async search() {
            const q=this.person.trim(), id=++requestId;
            this.people=[];
            if (q.length<2) { this.lookup=''; return; }
            this.lookup='Recherche en cours…';
            try {
                const users=await this.request(routes.personnes+'?q='+encodeURIComponent(q));
                if (id!==requestId || q!==this.person.trim()) return;
                this.people=users.filter(u=>!this.item.responsables.some(p=>p.id==u.id));
                this.lookup=this.people.length ? '' : 'Aucun autre compte trouvé.';
            } catch(e) { if (id===requestId) this.lookup=e.message; }
        },
        add(user) {
            this.item.responsables.push({...user, usages:['jurys']});
            this.touch();
            this.clearLookup();
            this.$refs.person.focus();
        },
        async request(url, body) {
            const headers = {Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content};
            const res=await fetch(url,{headers,cache:'no-store',...(body?{method:'POST',body:JSON.stringify(body),headers:{...headers,'Content-Type':'application/json'}}:{})}).catch(() => {
                throw Error('Connexion interrompue. Vérifiez votre réseau avant de réessayer.');
            });
            if (res.redirected || [401, 419].includes(res.status)) throw Error('Votre session a expiré. Reconnectez-vous avant de poursuivre.');
            if (res.status === 403) throw Error('Vous ne disposez pas des droits nécessaires pour cette action.');
            if (res.status === 429) throw Error('Trop de demandes. Patientez un instant avant de réessayer.');
            const data=await res.json().catch(()=>null);
            if (res.status === 409) throw Error('Les données ont changé. Vérifiez la version de l’année et refaites l’aperçu avant de confirmer.');
            if (res.status === 422) {
                const messages = Object.values(data?.errors || {}).flat().filter(m => typeof m === 'string' && !/departements\.\d+|validation\./i.test(m));
                throw Error([...new Set(messages)].join(' ') || 'Vérifiez les champs du formulaire et les rattachements avant de réessayer.');
            }
            if (!res.ok || !data) throw Error('Impossible de terminer cette action. Vérifiez les départements de l’année avant de réessayer.');
            return data;
        },
        async run(task) {
            if (this.busy) return;
            this.busy=true; this.error=''; this.message='';
            try { await task(); }
            catch(e) {
                this.$refs.modal.close();
                this.error=e.message;
                this.$nextTick(()=>this.$refs.error.focus());
            } finally { this.busy=false; }
        },
        changeYear(id) {
            if (this.dirty) {
                this.discardYear=id;
                this.review=null;
                this.$refs.modal.showModal();
            } else this.fetchYear(id);
        },
        fetchYear(id) {
            this.$refs.modal.close();
            this.run(async()=>this.load(await this.request(routes.etat+'?annee='+id)));
        },
        copy(id) {
            this.run(async()=>{
                const previous=await this.request(routes.etat+'?annee='+id);
                const items=previous.departements.filter(d=>!d.archive);
                if (!items.length) throw Error('Aucun département actif à reprendre.');
                this.state.departements=items.map(d=>({...d,id:null,responsables:[]}));
                this.select(0);
                this.touch();
                this.message='Périmètres repris en brouillon. Désignez les responsables de cette année avant de confirmer.';
            });
        },
        preview() {
            this.run(async()=>{
                const payload = {annee:this.state.annee, version:this.state.version, actif:this.state.actif, departements:this.list};
                pending = JSON.parse(JSON.stringify(payload));
                this.review=await this.request(routes.enregistrer,{...pending,confirmer:false});
                this.$refs.modal.showModal();
            });
        },
        save() {
            this.run(async()=>{
                const data=await this.request(routes.enregistrer,{...pending,confirmer:true});
                this.$refs.modal.close();
                this.load(data,this.current);
                this.message='Organisation enregistrée pour '+this.year+'.';
                window.dispatchEvent(new CustomEvent('toast',{detail:{type:'success',message:this.message}}));
            });
        },
        reset() { this.load(JSON.parse(saved)); this.message='Modifications annulées.'; }
    };
}
