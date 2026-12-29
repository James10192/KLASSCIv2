// Ne jamais présenter les identifiants internes de validation ni les erreurs serveur.
window.messageHarmonisation = function (response, data) {
    if (response.redirected || [401,419].includes(response.status)) return 'Votre session a expiré. Reconnectez-vous pour continuer.';
    if (response.status === 403) return 'Vous n’avez pas accès à cette action.';
    if (response.status === 429) return 'Patientez un instant avant de réessayer.';
    const lisible = texte => typeof texte === 'string' && !/(SQLSTATE|Exception|Stack trace|^The |\w+\.\d+\.|\w+_\w+|^Unprocessable|^validation\.)/i.test(texte);
    if (response.status === 409) return lisible(data?.message) ? data.message : 'La séance a changé. Actualisez les données.';
    if (response.status === 422) {
        const messages = Object.entries(data?.errors || {}).flatMap(([champ, erreurs]) => {
            if (champ.startsWith('regles.')) return 'Vérifiez les critères, les plafonds et les correspondances de notes.';
            if (champ === 'user_id') return 'Sélectionnez un membre de la séance.';
            if (/^ids(\.|$)/.test(champ)) return 'Sélectionnez les dossiers à traiter.';
            if (/^cibles(\.|$)/.test(champ)) return 'Vérifiez les jurys destinataires.';
            if (champ === 'signature') return 'Reprenez la comparaison avant de confirmer.';
            if (!Array.isArray(erreurs)) return [];
            return erreurs.map(texte => lisible(texte) ? texte : 'Vérifiez les informations saisies.');
        });
        return [...new Set(messages)].join('\n') || (lisible(data?.message) ? data.message : 'Vérifiez les informations saisies.');
    }
    return 'Impossible de terminer cette opération. Vérifiez votre connexion puis réessayez.';
};

window.harmonisationJury = function (base, juryId, options) {
    const url = juryId ? base + '/' + juryId : base;
    const numbers = new Intl.NumberFormat('fr-FR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const clone = value => JSON.parse(JSON.stringify(value));
    const initial = () => ({groupes: [], mapping: {td: [], cm: [], tp: []}});
    return {
        base, url, options, enabled:options.active, busy:false, error:'', message:'', ready:false, stale:false, recovery:null,
        etat:{dossiers:[], lignes:[], pilote:null, acteur:0}, rules:initial(), pv:'', files:[], file:null,
        selected:null, mat:null, row:{}, result:null, search:'', subject:'', filter:'all', limit:30,
        ids:[], preview:null, nominatif:false, recipient:'', confirmation:null, change:'',
        classeSearch:'', confirmationText:'', rulesDirty:false, roomPage:0,
        init() { if (juryId && options.active) this.run(() => this.read()); },
        correspondance(libelle) {
            const terme = this.classeSearch.trim().toLocaleLowerCase('fr');
            return !terme || libelle.toLocaleLowerCase('fr').includes(terme);
        },
        fmt(value) {
            if (value==null || String(value).trim()==='') return '—';
            const number=Number(String(value).replace(',', '.'));
            return Number.isFinite(number) ? numbers.format(number) : 'À vérifier';
        },
        identify(d) { return d ? [d.code, d.nom, d.matricule].filter(Boolean).join(' · ') : '—'; },
        label(id) { return this.identify(this.etat.dossiers.find(d=>d.etudiant_id===id)); },
        verdict(key) { return (key || 'À vérifier').replaceAll('_',' '); },
        get pilot() { return !!this.etat.pilote && this.etat.pilote === this.etat.acteur; },
        get filtered() {
            const term = this.search.trim().toLocaleLowerCase('fr');
            const drafts = new Set(this.etat.lignes.filter(l=>l.statut==='brouillon').map(l=>l.etudiant_id));
            return this.etat.dossiers.filter(d => (!term || this.identify(d).toLocaleLowerCase('fr').includes(term))
                && (this.filter==='all' || (this.filter==='draft' ? drafts.has(d.etudiant_id) : !!d.eligible === (this.filter==='eligible'))));
        },
        get subjects() {
            const groups = new Map();
            for (const m of this.selected?.matieres || []) {
                const name = 'S'+m.semestre+' · '+(m.ue || 'Hors UE');
                if (!(m.matiere+' '+name).toLowerCase().includes(this.subject.toLowerCase())) continue;
                if (!groups.has(name)) groups.set(name, []);
                groups.get(name).push(m);
            }
            return Array.from(groups, ([name,items])=>({name,items}));
        },
        get drafts() { return this.etat.lignes.filter(l=>l.statut==='brouillon'); },
        get chosen() { return this.drafts.filter(l=>this.ids.includes(l.id)); },
        get isolatedException() { return this.chosen.some(l=>l.derogation) && new Set(this.chosen.map(l=>l.etudiant_id)).size>1; },
        get selfReview() { return this.options.double && this.chosen.some(l=>l.auteur_id===this.etat.acteur); },
        get conforming() {
            const separate = new Set(this.drafts.filter(l=>l.derogation || (this.options.double && l.auteur_id===this.etat.acteur)).map(l=>l.etudiant_id));
            return this.drafts.filter(l=>!separate.has(l.etudiant_id)).map(l=>l.id);
        },
        get roomIds() { return this.filtered.slice(this.roomPage*8,this.roomPage*8+8).map(d=>d.etudiant_id); },
        get exportQuery() {
            const q = new URLSearchParams({nominatif: this.nominatif ? '1' : '0'});
            if (this.filtered.length!==this.etat.dossiers.length) q.set('ids', this.filtered.map(d=>d.etudiant_id).join(','));
            return '?' + q.toString();
        },
        resetFilter() { this.limit=30; this.roomPage=0; },
        async request(path, payload=null, root=url) {
            const headers = {Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content};
            const config = {headers,cache:'no-store'};
            if (payload !== null) {
                config.method='POST';
                if (payload instanceof FormData) {
                    payload.set('version',this.etat.version);
                    config.body=payload;
                } else {
                    headers['Content-Type']='application/json';
                    config.body=JSON.stringify({...payload,version:this.etat.version});
                }
            }
            const response = await fetch(root+'/'+path,config);
            const data = await response.json().catch(()=>null);
            if (!response.ok || response.redirected || !data) {
                if ([401,403,404,419].includes(response.status) || response.redirected) this.clearAccess();
                if (response.status===409) {
                    this.stale=true; this.result=null; this.preview=null; this.ids=[];
                }
                throw Error(window.messageHarmonisation(response, data));
            }
            return data;
        },
        async run(task) {
            if (this.busy) return;
            this.busy=true; this.error=''; this.message='';
            try { await task(); }
            catch (e) { this.error=e instanceof TypeError ? 'Connexion interrompue. Actualisez les données avant de réessayer.' : e.message; this.$nextTick(()=>this.$refs.error.focus()); }
            finally { this.busy=false; }
        },
        clearAccess() {
            this.ready=false; this.stale=false; this.recovery=null;
            this.etat={dossiers:[],lignes:[]}; this.open(null);
            this.rules=initial(); this.rulesDirty=false; this.pv=''; this.change=''; this.message='';
            this.preview=null; this.file=null; this.ids=[]; this.recipient='';
            this.search=''; this.nominatif=false; this.confirmation=null; this.confirmationText='';
            if (this.$refs?.xlsx) this.$refs.xlsx.value='';
            this.$refs?.justif?.reset();
        },
        // Seulement en mémoire, pour ce jury. Aucune simulation, sélection ou pièce copiée.
        compare(data) {
            const prior=this.etat;
            const resume=this.recovery;
            const row=resume?.row || this.row;
            const rules=resume?.rules || (data.droits.rules && this.rulesDirty ? clone(this.rules) : null);
            const pv=resume?.pv ?? (data.droits.enter && this.pv!==(prior.reference || '') ? this.pv : null);
            const review={row:null,rules,pv,canEdit:false,keepRow:false,keepRules:false,keepPv:false,
                from:resume?.from ?? prior.version, to:data.version};
            if ((data.droits.propose || data.droits.enter) && row?.matiere_id && (row.points!=null || row.motif || row.vote || row.evaluation_id || row.composante!=='td' || row.objectif!=='matiere')) {
                const dossier=data.dossiers.find(d=>d.etudiant_id===row.etudiant_id);
                const target=m=>m.matiere_id===row.matiere_id && m.semestre===row.semestre;
                const mat=dossier?.matieres.find(target);
                const evaluation=row.composante==='evaluation';
                const note=m=>evaluation ? m?.evaluations?.find(e=>e.id===row.evaluation_id)?.note : m?.[row.composante];
                if (!mat || (evaluation && row.evaluation_id && !mat.evaluations.some(e=>e.id===row.evaluation_id))) {
                    this.message='La matière ou le dossier n’est plus accessible. La saisie correspondante a été effacée.';
                } else {
                    const draft=data.lignes.find(l=>l.statut==='brouillon' && l.etudiant_id===row.etudiant_id &&
                        target(l) && l.composante===row.composante && (!evaluation || l.evaluation_id===row.evaluation_id));
                    review.row=clone(row);
                    review.title=[dossier.code,mat.matiere,'S'+mat.semestre,
                        evaluation ? 'Évaluation' : row.composante.toUpperCase()].join(' · ');
                    review.before=resume ? resume.before : note(this.mat);
                    review.now=note(mat);
                    review.other=draft?.points;
                    review.canEdit=dossier.moyenne!==null && !draft && (dossier.eligible || data.droits.override);
                    review.keepRow=review.canEdit;
                }
            }
            if (!review.row && !rules && pv===null) return null;
            review.previousRules=resume?.previousRules ?? this.describeRules(prior.regles);
            review.currentRules=this.describeRules(data.regles);
            return review;
        },
        describeRules(rules) {
            const names={moyenne:'Moyenne',credits:'Crédits',ue_manquantes:'UE non acquises',eliminatoire:'Note éliminatoire'};
            const parts=(rules.groupes || []).map(g=>g.map(c=>[names[c.champ],c.operateur,this.fmt(c.valeur)].join(' ')).join(' et '));
            const limits=[['max_etudiant','Points par étudiant'],['max_matiere','Points par matière'],['max_matieres','Matières']];
            for (const [key,title] of limits) if (rules[key]!=null && rules[key]!=='') parts.push(title+' ≤ '+(key==='max_matieres' ? rules[key] : this.fmt(rules[key])));
            for (const key of ['td','cm','tp']) if (rules.mapping?.[key]?.length) parts.push(key.toUpperCase()+' · '+rules.mapping[key].join(', '));
            return parts.join(' / ') || 'Aucune condition ni plafond';
        },
        resolveReview(recover) {
            const r=this.recovery;
            if (!r || this.busy || this.stale) return;
            if (this.etat.version!==r.to || (r.row && this.selected?.etudiant_id!==r.row.etudiant_id)) {
                this.stale=true;
                return;
            }
            if (recover) {
                if (r.keepRules && r.rules) { this.rules=clone(r.rules); this.rulesDirty=true; }
                if (r.keepPv && r.pv!==null) this.pv=r.pv;
                if (r.keepRow && r.canEdit) {
                    this.mat=this.selected.matieres.find(m=>m.matiere_id===r.row.matiere_id && m.semestre===r.row.semestre);
                    this.row=clone(r.row);
                    this.row.vote=null;
                    this.row.derogation=!this.selected.eligible || this.row.derogation;
                }
            }
            this.recovery=null;
            this.message=recover ? 'Saisie récupérée pour relecture. Vérifiez les conditions et refaites toute simulation avant enregistrement.'
                : 'Données du jury conservées. Les saisies locales ont été écartées.';
            this.$nextTick(()=> (this.$refs.editor || this.$refs.reviewStatus)?.focus());
        },
        async read() {
            const data=await this.request('etat');
            const prior=this.etat;
            const lost=prior.droits && Object.keys(prior.droits).some(key=>prior.droits[key] && !data.droits?.[key]);
            if (!data.droits || data.jury_id!==juryId || (prior.acteur && prior.acteur!==data.acteur) || lost) {
                this.clearAccess();
                throw Error('Vos accès ont changé. Ouvrez à nouveau le jury pour vérifier vos droits.');
            }
            const current=this.recovery?.row?.etudiant_id ?? this.selected?.etudiant_id;
            const recovery=this.ready && !data.verrouille ? this.compare(data) : null;
            this.etat=data;
            this.rules={...initial(),...clone(data.regles)};
            this.rulesDirty=false;
            this.pv=data.reference || '';
            this.ready=true; this.stale=false; this.ids=[]; this.preview=null;
            this.open(data.dossiers.find(d=>d.etudiant_id===current) || null);
            this.recovery=recovery;
            if (recovery) this.$nextTick(()=>this.$refs.reviewTitle?.focus());
        },
        saveOptions() {
            this.run(async()=>{
                await this.request('options',this.options,base);
                this.message='Paramètres enregistrés.';
                this.enabled=this.options.active;
                if (juryId && this.options.active) await this.read();
                else this.ready=false;
            });
        },
        ask(text, task) {
            this.confirmationText=text; this.confirmation=task;
            this.$refs.confirm.showModal();
        },
        confirmAction() {
            this.$refs.confirm.close();
            const fn=this.confirmation;
            this.confirmation=null;
            fn();
        },
        open(d,focus=false) {
            this.selected=d; this.subject=''; this.mat=null; this.row={}; this.result=null;
            if (d && focus) this.$nextTick(()=>this.$refs.detail.focus());
        },
        choose(m) {
            this.mat=m; this.result=null;
            this.row={etudiant_id:this.selected.etudiant_id,matiere_id:m.matiere_id,semestre:m.semestre,
                composante:'td',evaluation_id:null,objectif:'matiere',points:null,motif:'',vote:null,derogation:!this.selected.eligible};
            this.$nextTick(()=>this.$refs.editor?.focus());
        },
        issue() {
            this.ask('Émettre le PV officiel et verrouiller les décisions de ce jury ?',()=>this.run(()=>this.mutate('emettre',{})));
        },
        async mutate(path,payload) {
            const data=await this.request(path,payload);
            this.message=data.pv ? ('PV émis · '+data.pv.numero) : (data.message || 'Enregistré.');
            this.stale=true;
            // Un échec de la relecture ne doit pas ressusciter une saisie déjà enregistrée.
            if (path==='saisir') { this.row={}; this.result=null; this.mat=null; }
            if (path==='regles') this.rulesDirty=false;
            if (path==='pv') this.etat.reference=this.pv;
            await this.read();
            window.dispatchEvent(new CustomEvent('toast',{detail:{type:'success',message:this.message}}));
        },
        decimal(value, min=0, max=Number.MAX_SAFE_INTEGER) {
            if (value==null || value==='') return null;
            const text=String(value).replace(',', '.');
            if (!/^[0-9]+(?:[.][0-9]{1,2})?$/.test(text) || Number(text)<min || Number(text)>max) {
                throw new Error(min>0 ? 'Ajoutez entre 0,01 et 20 points, avec deux décimales au maximum.'
                    : 'Vérifiez les seuils et plafonds. Utilisez un nombre positif ou nul avec deux décimales au maximum.');
            }
            return Number(text);
        },
        numericRules() {
            const rules=clone(this.rules);
            for (const group of rules.groupes || []) {
                for (const c of group) {
                    c.valeur=this.decimal(c.valeur);
                    if (c.valeur===null || (c.champ==='eliminatoire' && ![0,1].includes(c.valeur))) {
                        throw new Error('Vérifiez chaque seuil. Pour une note éliminatoire, indiquez 0 ou 1.');
                    }
                }
            }
            for (const key of ['max_etudiant','max_matiere']) rules[key]=this.decimal(rules[key]);
            return rules;
        },
        simulate() {
            this.result=null;
            const input=clone(this.row);
            if (input.composante!=='evaluation') input.evaluation_id=null;
            this.run(async()=>{
                input.points=this.decimal(input.points,0.01,20);
                const {resultat}=await this.request('simuler',{ligne:input});
                this.row={...input,points:resultat.points};
                this.result=resultat;
            });
        },
        save() {
            if (!this.result) return;
            this.run(()=>this.mutate('saisir',{ligne:clone(this.row)}));
        },
        batch(action) {
            const ids=Array.from(this.ids);
            if (!ids.length) return;
            this.ask((action==='valider'?'Valider':'Annuler')+' les '+ids.length+' propositions cochées ?',
                ()=>this.run(()=>this.mutate(action,{ids})));
        },
        addCondition(group) { group.push({champ:'moyenne',operateur:'>=',valeur:0}); this.rulesDirty=true; },
        saveRules() {
            const old=new Map(this.etat.dossiers.map(d=>[d.etudiant_id,d.eligible]));
            this.ask('Appliquer les conditions et revoir les dossiers concernés ?',()=>this.run(async()=>{
                await this.mutate('regles',{regles:this.numericRules()});
                const changed=this.etat.dossiers.filter(d=>old.get(d.etudiant_id)!==d.eligible);
                this.change=changed.length ? changed.map(d=>d.code+(d.eligible?' entre':' sort')).join(' · ') : 'La liste des bénéficiaires reste identique.';
            }));
        },
        upload() {
            const form=new FormData(this.$refs.justif);
            this.run(async()=>{await this.mutate('pv',form);this.$refs.justif.querySelector('[type=file]').value='';});
        },
        importSheet(confirm) {
            const form=new FormData();
            form.set('fichier',this.file);
            form.set('confirmer',confirm?'1':'0');
            if (confirm) this.ask('Créer les brouillons du classeur contrôlé ?',()=>this.run(async()=>{
                await this.mutate('importer',form);this.file=null;this.$refs.xlsx.value='';
            }));
            else this.run(async()=>{this.preview=null;this.preview=(await this.request('importer',form)).lignes;});
        },
        project(mode,extra={}) {
            this.run(async()=>{
                const data=await this.request('projeter',{mode,...extra});
                this.message=data.message || 'Projection mise à jour.';
                if (data.version!=null) this.etat.version=data.version;
                if (['prendre','ceder','stop'].includes(mode)) await this.read();
            });
        }
    };
};
