window.syntheseDepartements = function(url) {
    const vide=()=>({rows:[],choix:{},selection:{},classes:0,etudiants:0});
    return {
        bilan:vide(), champ:'', titre:'', recherche:'', charge:false, attente:false, alerte:'', retour:'',
        groupe:null,source:null,cibles:[],comparaison:null,
        get filtreActif(){
            return Object.entries(this.bilan.selection).some(([champ, valeur]) => champ !== 'annee' && valeur != null && valeur !== '');
        },
        get possibilites(){
            return Object.entries(this.bilan.choix[this.champ]||{}).filter(([,v])=>v.toLowerCase().includes(this.recherche.trim().toLowerCase()));
        },
        ouvrir(champ,titre){this.champ=champ;this.titre=titre;this.recherche='';},
        filtrer(id){
            const filtre={};
            for(const [k,v] of Object.entries(this.bilan.selection)){
                if(k===this.champ){filtre[k]=id;break;}
                filtre[k]=v;
            }
            this.charger(filtre);
        },
        reference(g,j){
            this.groupe=g?.id??null;this.source=j?.id??null;this.cibles=[];this.comparaison=null;
        },
        decrire(r){
            const noms={moyenne:'Moyenne',credits:'Crédits',ue_manquantes:'UE manquantes',eliminatoire:'Éliminatoire'};
            const groupes=r.groupes.map(g=>g.map(c=>[noms[c.champ],c.operateur,c.valeur].join(' ')).join(' et ')).join(' ou ');
            return (groupes||'Sans critère')+' · Plafonds par étudiant '+(r.max_etudiant??'—')+', par matière '+(r.max_matiere??'—')+', nombre de matières '+(r.max_matieres??'—');
        },
        async requete(path,body){
            const headers={Accept:'application/json'};
            const config={headers,cache:'no-store'};
            if(body){
                headers['X-CSRF-TOKEN']=document.querySelector('meta[name=csrf-token]').content;
                headers['Content-Type']='application/json';
                Object.assign(config,{method:'POST',body:JSON.stringify(body)});
            }
            const response=await fetch(url+path,config);
            if(response.ok && !response.redirected) return response;
            if([401,403,419].includes(response.status)||response.redirected){this.bilan=vide();this.reference();this.charge=false;}
            const error=await response.json().catch(()=>null);
            throw Error(window.messageHarmonisation(response, error));
        },
        async operation(action){
            if(this.attente)return;
            this.attente=true;this.alerte='';this.retour='';
            try {await action();}
            catch(e){this.comparaison=null;this.alerte=(e instanceof TypeError || e instanceof SyntaxError) ? 'Impossible de charger la synthèse. Vérifiez votre connexion puis actualisez.' : e.message;}
            finally{this.attente=false;}
        },
        charger(filtres=this.bilan.selection){
            this.operation(async()=>{
                this.reference();
                this.bilan=await (await this.requete('?'+new URLSearchParams(filtres))).json();
                this.charge=true;
            });
        },
        diffuser(confirmer){
            this.operation(async()=>{
                const resultat=await (await this.requete('/diffuser',{source:this.source,cibles:this.cibles,signature:confirmer?this.comparaison.signature:null})).json();
                if(confirmer){this.retour=resultat.message;this.reference();}
                else this.comparaison=resultat;
            });
        },
        excel(){
            this.operation(async()=>{
                const response=await this.requete('/excel?'+new URLSearchParams(this.bilan.selection));
                const a=document.createElement('a');
                a.href=URL.createObjectURL(await response.blob());a.download='synthese-departements.xlsx';
                a.click();setTimeout(()=>URL.revokeObjectURL(a.href),10000);
            });
        },
    };
};
