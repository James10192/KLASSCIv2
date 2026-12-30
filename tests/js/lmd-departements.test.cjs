const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/lmd-departements.js'), 'utf8');

function setup() {
    const app = vm.runInNewContext(source + '\ndepartementsLmd')({
        droits: {manage: true, assign: true}, annee: 1, annees: [{id:1,nom:'2026'}],
        sans_parcours: [{id:30,nom:'Sans parcours'}],
        domaines: [{id:1,nom:'Sciences',mentions:[{id:2,nom:'Génie civil',parcours:[
            {id:4,nom:'Géologie',classes:[{id:10,nom:'L1'}]},
            {id:5,nom:'Urbanisme',classes:[{id:20,nom:'L2'}]}
        ]}]}],
        departements: [
            {id:1,nom:'Scientifique',code:'SCI',archive:false,regles:[{type:'domaine',id:1,exclure:false}],responsables:[{id:3,usages:['jurys']}]},
            {id:2,nom:'Autre',code:'AUT',archive:false,regles:[],responsables:[{id:4,usages:['pedagogie']}]}
        ]
    }, {});
    app.init();
    return app;
}

test('Le guide distingue parcours incomplet, exception et responsable sans usage jurys', () => {
    const app = setup();
    assert.equal(app.attached, 2);
    assert.equal(app.outside.length, 1);
    assert.equal(app.missingOwner, 1);
    app.toggle(app.rows.find(r => r.key === 'parcours-4'));
    assert.equal(app.unassigned, 1);
    app.issueSearch = 'geologie';
    assert.equal(app.issues[0].id, 10);
    app.unresolved = true;
    assert.equal(app.visible.map(r => r.key).join(','),'domaine-1,mention-2,parcours-4');
    app.query = 'L2';
    assert.equal(app.visible.length, 0);
    app.select(1);
    assert.equal(app.query, '');
    assert.equal(app.unresolved, false);
    app.toggle(app.rows.find(r => r.key === 'parcours-4'));
    assert.equal(app.unassigned, 0);
    assert.equal(app.counts[1].classes, 1);
    assert.equal(app.attached, 2);
});

test('Un conflit de domaine est compté une seule fois et une exception peut être annulée', () => {
    const app = setup();
    app.select(1);
    app.toggle(app.rows[0]);
    assert.equal(app.conflicts.length,1);
    assert.equal(app.conflicts[0].names,'Scientifique · Autre');
    assert.equal(app.unassigned,2);
    app.reset();
    assert.equal(app.dirty,false);
    assert.equal(app.conflicts.length,0);
    assert.equal(app.unassigned,0);
});

test('Le bilan respecte une lecture limitée aux rattachements transmis', () => {
    const app = setup();
    app.load({...app.state,droits:{manage:false,assign:false},departements:[{...app.list[1],regles:[],responsables:[]}],
        rattachements:[{classe_id:20,departement_id:2}],sans_parcours:[],
        domaines:[{id:1,nom:'Sciences',mentions:[{id:2,nom:'Génie civil',parcours:[{id:5,nom:'Urbanisme',classes:[{id:20,nom:'L2'}]}]}]}]});
    assert.equal(app.attached,1);
    assert.equal(app.outside.length,0);
    assert.equal(app.rows.length,3);
    assert.equal(app.rows[2].detail,'Rattaché');
});

test('Le résumé des changements est recalculé à chaque aperçu', () => {
    const app = setup();
    app.review={changements:[{action:'Transfert'},{action:'Retrait'},{action:'Transfert'}]};
    assert.equal(app.changeTotals.map(c => c.action+c.n).join(','),'Transfert2,Retrait1');
    app.review=null;
    assert.equal(app.changeTotals.length,0);
});

test('Les dossiers sans domaine ou mention comptent les classes sans créer de règle fictive', () => {
    const app = setup();
    app.state.domaines = [{id:null,nom:'Domaine non renseigné',mentions:[
        {id:null,nom:'Mention non renseignée',parcours:[{id:4,nom:'Géologie',classes:[{id:10,nom:'L1'}]}]},
        {id:2,nom:'Génie civil',parcours:[{id:5,nom:'Urbanisme',classes:[{id:20,nom:'L2'}]}]}
    ]}];
    app.compute();
    assert.equal(app.attached, 0);
    for (const row of app.rows.filter(r => r.id===null)) app.toggle(row);
    assert.equal(app.dirty, false);
    app.toggle(app.rows.find(r => r.key==='parcours-4'));
    assert.equal(app.attached, 1);
    assert.equal(app.rows[0].partial, true);
    app.toggle(app.rows.find(r => r.key==='mention-2'));
    assert.equal(app.attached, 2);
    assert.equal(app.rows[0].checked, true);
    assert.equal(app.outside.length, 1);
    app.state.droits = {manage:false,assign:false};
    app.state.rattachements = [{classe_id:10,departement_id:1},{classe_id:20,departement_id:2}];
    for (const d of app.list) d.regles = [];
    app.compute();
    assert.equal(app.attached, 2);
    assert.equal(app.counts[0].classes, 1);
    assert.equal(app.counts[1].classes, 1);
});
