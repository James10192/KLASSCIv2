'use strict';
const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const blade = fs.readFileSync(path.resolve(__dirname, '../../resources/views/esbtp/annonces/_form-scripts.blade.php'), 'utf8');
const debut = blade.indexOf('        const remoteInput =');
const fin = blade.indexOf("        document.getElementById('filiere_filter')", debut);
assert.ok(debut >= 0 && fin > debut);
const source = blade.slice(debut, fin);

function element() {
    const listeners = new Map();
    return {
        value: '', hidden: false, textContent: '',
        addEventListener(name, fn) { listeners.set(name, fn); },
        emit(name) { listeners.get(name)?.({target:this, currentTarget:this}); },
    };
}

function env() {
    const nodes = new Map(['etudiants_search', 'classe_etudiant_filter', 'etudiants-info',
        'etudiants_load_more', 'etudiants_retry', 'etudiantsModal'].map(id => [id, element()]));
    const appels = [], timers = new Map();
    let id = 0;
    const selection = {
        options: [{value:'9', label:'Historique', selected:true}],
        dataset: {searchUrl:'/search'},
        get selectedOptions() {return this.options.filter(o => o.selected);},
        replaceChildren(...options) {this.options = options;},
    };
    function Option(label, value, initial, selected) {Object.assign(this, {label, value, selected});}
    const window = element();
    window.location = {origin:'https://example.test'};
    const contexte = {
        window, document:{getElementById:id => nodes.get(id)}, URL, AbortController, Option,
        etudiantsSelect:selection, choicesInstances:{}, originalEtudiantsOptions:[
            {value:'9', label:'Historique', selected:true, customProperties:{currentYear:'0'}},
        ],
        updateRecipientSummaries:()=>{},
        setTimeout:fn=>{timers.set(++id, fn);return id;},
        clearTimeout:n=>timers.delete(n),
        fetch:(url, options)=>new Promise(resolve=>appels.push({url,options,resolve})),
    };
    vm.runInNewContext(source, contexte);
    const tick = ()=>{const callbacks=[...timers.values()];timers.clear();callbacks.forEach(fn=>fn());};
    const saisir = q=>{nodes.get('etudiants_search').value=q;nodes.get('etudiants_search').emit('input');};
    return {nodes, appels, tick, saisir, selection, window, open:()=>nodes.get('etudiantsModal').emit('shown.bs.modal'),
        close:()=>nodes.get('etudiantsModal').emit('hidden.bs.modal')};
}

const ok = (id, next_page=null)=>({ok:true,json:async()=>({data:[{id,label:'Étudiant '+id,current_year:true}],next_page})});
const tour = ()=>new Promise(resolve=>setImmediate(resolve));

test('aucune lecture avant ouverture, dernier filtre seul et choix historique conservé', async()=>{
    const e=env();
    assert.equal(e.appels.length,0);
    e.open();
    assert.equal(e.appels.length,1);
    e.saisir('K'); e.saisir('Kouadio'); e.tick();
    assert.equal(e.appels.length,1);
    assert.equal(e.appels[0].options.signal.aborted,false);
    e.appels[0].resolve(ok(1)); await tour();
    assert.equal(e.appels.length,2);
    assert.equal(e.appels[1].url.searchParams.get('q'),'Kouadio');
    assert.deepEqual(e.selection.options.map(o=>o.value),['9']);
    e.appels[1].resolve(ok(2,2)); await tour();
    assert.deepEqual(e.selection.options.map(o=>o.value),['9','2']);
    assert.equal(e.selection.selectedOptions[0].value,'9');
    e.nodes.get('etudiants_load_more').emit('click');
    assert.equal(e.appels[2].url.searchParams.get('page'),'2');
    e.appels[2].resolve(ok(3)); await tour();
    assert.deepEqual(e.selection.options.map(o=>o.value),['9','2','3']);
});

for(const status of [429,503]) {
    test('surcharge '+status+' sans relance implicite', async()=>{
        const e=env();
        e.open(); e.saisir('dernier'); e.tick();
        e.appels[0].resolve({ok:false,status}); await tour();e.tick();
        assert.equal(e.appels.length,1);
        assert.equal(e.nodes.get('etudiants_retry').hidden,false);
        assert.equal(e.selection.selectedOptions[0].value,'9');
        e.nodes.get('etudiants_retry').emit('click');
        assert.equal(e.appels[1].url.searchParams.get('q'),'dernier');
        e.appels[1].resolve(ok(4)); await tour();
        assert.deepEqual(e.selection.options.map(o=>o.value),['9','4']);
    });
}

test('fermeture puis réouverture pendant la lecture ne lance pas deux requêtes serveur',async()=>{
    const e=env();e.open();e.close();e.open();
    assert.equal(e.appels.length,1);
    e.appels[0].resolve(ok(1));await tour();
    assert.equal(e.appels.length,2);
    assert.deepEqual(e.selection.options.map(o=>o.value),['9']);
    e.appels[1].resolve(ok(2));await tour();
    assert.deepEqual(e.selection.options.map(o=>o.value),['9','2']);
});
