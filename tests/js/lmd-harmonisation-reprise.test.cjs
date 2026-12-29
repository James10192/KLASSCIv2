const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const code=fs.readFileSync(path.resolve(__dirname,'../../public/js/lmd-harmonisation.js'),'utf8');

function fixture() {
    const state={
        acteur:3,jury_id:14,version:7,reference:'PV-1',verrouille:false,
        droits:{enter:true,propose:false,override:true,rules:true,identity:true,project:true},
        dossiers:[{etudiant_id:1,eligible:true,code:'J-01',nom:'Fictif',matieres:[
            {matiere_id:21,semestre:1,matiere:'Calcul',cm:9.5,evaluations:[{id:4,note:10}]},
            {matiere_id:21,semestre:2,matiere:'Calcul',cm:11,evaluations:[]}
        ]}],
        lignes:[{id:13,statut:'brouillon',etudiant_id:1,matiere_id:21,semestre:2,composante:'cm',points:1}],
        regles:{groupes:[],max_etudiant:2,mapping:{td:['TD'],cm:[],tp:[]}}
    };
    const calls=[],responses=[];
    const fetch=async(url,config)=>{
        calls.push([url,config.method || 'GET']);
        const [status,body,redirected]=responses.shift();
        return {ok:status===200,status,redirected,json:async()=>body};
    };
    const window={dispatchEvent(){}},document={querySelector:()=>({content:'test'})};
    new Function('window','document','fetch','CustomEvent',code)(window,document,fetch,class {});
    const component=window.harmonisationJury('/jury',14,{active:true});
    const dossier=state.dossiers[0];
    Object.assign(component,{$nextTick:f=>f(),$refs:{editor:{focus(){}},error:{focus(){}}},
        etat:state,ready:true,selected:dossier,mat:dossier.matieres[0],pv:'PV-2',
        row:{etudiant_id:1,matiere_id:21,semestre:1,composante:'cm',points:0.5,
             motif:'Décision fictive',objectif:'ue',vote:'majorite',derogation:true},
        result:{points:0.5},rules:{...state.regles,max_etudiant:3},rulesDirty:true,
        ids:[13],preview:[{points:2}],search:'Fictif',file:{name:'test.xlsx'}});
    const next=structuredClone(state);
    next.version=8;
    next.dossiers[0].matieres[0].cm=9.75;
    next.regles.max_etudiant=1.5;
    return {component,next,responses,calls};
}

test('409 puis relecture : aucune écriture automatique, comparaison et reprise sélective',async()=>{
    const {component:c,responses,calls,next}=fixture();
    responses.push([409,{message:'La séance a changé.'}],[200,next]);
    await assert.rejects(c.mutate('saisir',{ligne:c.row}),/séance a changé/);
    assert.equal(c.stale,true);
    assert.deepEqual(c.ids,[]);
    assert.equal(c.preview,null);
    assert.equal(c.result,null);
    await c.read();
    assert.equal(c.recovery.from,7);
    assert.equal(c.recovery.to,8);
    assert.equal(c.recovery.before,9.5);
    assert.equal(c.recovery.now,9.75);
    assert.equal(c.recovery.canEdit,true);
    assert.notEqual(c.recovery.previousRules,c.recovery.currentRules);
    assert.equal(c.rules.max_etudiant,1.5);
    assert.deepEqual(c.row,{});
    c.recovery.keepRules=true;
    c.resolveReview(true);
    assert.equal(c.rules.max_etudiant,3);
    assert.equal(c.rulesDirty,true);
    assert.equal(c.pv,'PV-1');
    assert.equal(c.row.points,0.5);
    assert.equal(c.row.motif,'Décision fictive');
    assert.equal(c.row.vote,null);
    assert.equal(c.mat.cm,9.75);
    assert.equal(c.result,null);
    assert.equal(c.recovery,null);
    c.save();
    assert.deepEqual(calls,[['/jury/14/saisir','POST'],['/jury/14/etat','GET']]);
    assert.equal(c.etat.lignes[0].id,13);
});
test('abandon explicite, y compris après interruption de la relecture',async()=>{
    const {component:c,responses,next}=fixture();
    responses.push([503,{}],[200,next]);
    await assert.rejects(c.read());
    assert.equal(c.row.points,0.5);
    await c.read();
    c.resolveReview(false);
    assert.equal(c.recovery,null);
    assert.deepEqual(c.row,{});
    assert.deepEqual(c.rules,next.regles);
    assert.equal(c.pv,next.reference);
});
test('cible déjà occupée : comparaison seule et reprise de la référence du PV',async()=>{
    const {component:c,responses,next}=fixture();
    next.lignes[0].semestre=1;
    responses.push([200,next]);
    await c.read();
    assert.equal(c.recovery.canEdit,false);
    assert.equal(c.recovery.other,1);
    c.recovery.keepPv=true;
    c.resolveReview(true);
    assert.deepEqual(c.row,{});
    assert.equal(c.pv,'PV-2');
    assert.equal(c.rulesDirty,false);
});
for (const reason of ['acteur','jury_id','project','identity','enter','rules','override']) {
    test('purge après changement de contexte ou de droits · '+reason,async()=>{
        const {component:c,responses,next}=fixture();
        responses.push([200,next]);
        await c.read();
        const other=structuredClone(next);
        if (reason in other) other[reason]++;
        else other.droits[reason]=false;
        responses.push([200,other]);
        await assert.rejects(c.read(),/accès ont changé/);
        assert.equal(c.recovery,null);
        assert.equal(c.ready,false);
        assert.equal(c.file,null);
        assert.equal(c.search,'');
        assert.equal(c.pv,'');
        assert.deepEqual(c.etat.dossiers,[]);
    });
}
for (const status of [401,403,404,419,302]) {
    test('purge sur refus HTTP ou redirection · '+status,async()=>{
        const {component:c,responses}=fixture();
        responses.push([status,{},status===302]);
        await assert.rejects(c.read());
        assert.equal(c.selected,null);
        assert.equal(c.result,null);
        assert.equal(c.ready,false);
        assert.deepEqual(c.row,{});
        assert.equal(c.rulesDirty,false);
    });
}
for (const reason of ['verrou','dossier','matière','évaluation']) {
    test('ne pas restaurer de saisie hors périmètre · '+reason,async()=>{
        const {component:c,responses,next}=fixture();
        if (reason==='verrou') next.verrouille=true;
        if (reason==='dossier') next.dossiers=[];
        if (reason==='matière') next.dossiers[0].matieres.shift();
        if (reason==='évaluation') {
            Object.assign(c.row,{composante:'evaluation',evaluation_id:4});
            next.dossiers[0].matieres[0].evaluations=[];
        }
        responses.push([200,next]);
        await c.read();
        assert.equal(c.recovery?.row??null,null);
        c.resolveReview(true);
        assert.deepEqual(c.row,{});
    });
}
test('une écriture réussie suivie d’une lecture en échec ne repropose pas les points',async()=>{
    const {component:c,responses,next}=fixture();
    responses.push([200,{}],[503,{}],[200,next]);
    await assert.rejects(c.mutate('saisir',{ligne:c.row}));
    await c.read();
    assert.equal(c.recovery.row,null);
    assert.deepEqual(c.row,{});
});
test('version changée pendant la décision de reprise : imposer une nouvelle lecture',async()=>{
    const {component:c,responses,next}=fixture();
    responses.push([200,next]);
    await c.read();
    c.etat.version++;
    c.resolveReview(true);
    assert.equal(c.stale,true);
    assert.deepEqual(c.row,{});
    assert.equal(c.recovery.row.points,0.5);
});

test('un dossier devenu incomplet ne permet pas la reprise même avec dérogation',async()=>{
    const {component:c,responses,next}=fixture();
    next.dossiers[0].moyenne=null;
    next.dossiers[0].eligible=false;
    responses.push([200,next]);
    await c.read();
    assert.equal(c.recovery.canEdit,false);
    c.resolveReview(true);
    assert.deepEqual(c.row,{});
});

test('le séparateur décimal ne change jamais le nombre de points',()=>{
    const {component:c}=fixture();
    for (const input of ['0,50','0.50',0.5]) assert.equal(c.decimal(input,0.01,20),0.5);
    for (const input of ['1,2.3','0.001','20,01','0','-1','1e1','12.']) assert.throws(()=>c.decimal(input,0.01,20));
    assert.equal(c.decimal(''),null);
    assert.equal(c.fmt('1,2.3'),'À vérifier');
    assert.equal(c.fmt(' '),'—');
    c.rules={groupes:[[{champ:'moyenne',valeur:'9,75'}]],max_etudiant:'1.50',max_matiere:''};
    assert.deepEqual(c.numericRules(),{groupes:[[{champ:'moyenne',valeur:9.75}]],max_etudiant:1.5,max_matiere:null});
    assert.equal(c.rules.groupes[0][0].valeur,'9,75');
    c.rules.groupes[0][0]={champ:'eliminatoire',valeur:'0,5'};
    assert.throws(()=>c.numericRules());
});
