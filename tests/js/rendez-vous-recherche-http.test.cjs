'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const blade = fs.readFileSync(path.resolve(__dirname, '../../resources/views/esbtp/rendez-vous/recherche/index.blade.php'), 'utf8');
const source = blade.slice(blade.indexOf('<script>') + 8, blade.lastIndexOf('</script>'))
    .replace("{{ request()->filled('quand') ? 'true' : 'false' }}", 'false');
const flush = () => new Promise(resolve => setImmediate(resolve));
function env() {
    const appels = [], timers = new Map(), handlers = {}, hist = [];
    let id = 0;
    const champ = {value:'',addEventListener:(k,f)=>handlers[k]=f};
    const statut = {textContent:'',hidden:true};
    const zone = {innerHTML:'initial',classList:{toggle(){}},setAttribute(){},removeAttribute(){}};
    const form = {action:'/rdv',addEventListener:(k,f)=>handlers[k]=f,
        querySelector:s=>s==='input[name="q"]'?champ:null};
    const window = {location:{href:'/rdv',search:''},history:{pushState:(_a,_b,url)=>hist.push(url)},addEventListener:(k,f)=>handlers[k]=f};
    const ctx = {window,document:{querySelector:s=>s==='[data-rdr-form]'?form:statut,getElementById:()=>zone},
        URLSearchParams,FormData:class { constructor(){return [['q',champ.value]];} },
        DOMParser:class { parseFromString(html){return {getElementById:()=>({innerHTML:html})};} },
        setTimeout:f=>{timers.set(++id,f);return id;},clearTimeout:n=>timers.delete(n),
        fetch:(url,options)=>new Promise(resolve=>appels.push({url,options,resolve}))};
    vm.runInNewContext(source,ctx);
    return {appels,zone,statut,hist,saisir:q=>{champ.value=q;handlers.input({isComposing:false});},
        submit:()=>handlers.submit({preventDefault(){}}),
        tick:()=>{const a=[...timers.values()];timers.clear();a.forEach(f=>f());}};
}
const ok = html=>({ok:true,status:200,text:async()=>html});
test('une seule lecture active, dernier filtre et historique seulement',async()=>{
    const e=env();e.saisir('abc');e.tick();e.saisir('abcd');e.tick();e.saisir('abcde');e.tick();
    assert.equal(e.appels.length,1);assert.equal(e.appels[0].options.signal,undefined);
    e.appels[0].resolve(ok('ancien'));await flush();
    assert.equal(e.zone.innerHTML,'initial');assert.equal(e.appels.length,2);
    assert.match(e.appels[1].url,/abcde$/);e.submit();assert.equal(e.appels.length,2);
    e.appels[1].resolve(ok('récent'));await flush();
    assert.equal(e.zone.innerHTML,'récent');assert.deepEqual(e.hist,['/rdv?q=abcde']);
});
for(const status of [429,503]) test('surcharge '+status+' annule attente et temporisation',async()=>{
    const e=env();e.saisir('abc');e.tick();e.saisir('abcd');e.tick();e.saisir('abcde');
    e.appels[0].resolve({ok:false,status});await flush();e.tick();
    assert.equal(e.appels.length,1);assert.match(e.statut.textContent,/surchargé/);
    assert.equal(e.zone.innerHTML,'initial');e.submit();assert.equal(e.appels.length,2);
    e.appels[1].resolve(ok('reprise'));await flush();assert.equal(e.zone.innerHTML,'reprise');
});
test('saisie courte invalide une réponse mais reste accessible par submit',async()=>{
    const e=env();e.saisir('abc');e.tick();e.saisir('a');e.tick();
    e.appels[0].resolve(ok('ancien'));await flush();assert.equal(e.appels.length,1);
    assert.equal(e.zone.innerHTML,'initial');e.submit();assert.match(e.appels[1].url,/q=a$/);
    e.appels[1].resolve(ok('court'));await flush();assert.equal(e.zone.innerHTML,'court');
});
