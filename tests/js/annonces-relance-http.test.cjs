'use strict';
const test = require('node:test'), assert = require('node:assert/strict');
const fs = require('node:fs'), vm = require('node:vm'), path = require('node:path');
const source = fs.readFileSync(path.resolve(__dirname,'../../public/js/annonces-relance.js'),'utf8');
const flush = () => new Promise(resolve => setImmediate(resolve));
function env() {
    const nodes = new Map(), events = {}, calls = [], dispatched = [];
    function get(id) {
        if (!nodes.has(id)) nodes.set(id,{handlers:{},hidden:false,disabled:false,checked:false,textContent:'',addEventListener(k,f){this.handlers[k]=f;}});
        return nodes.get(id);
    }
    const modal = {show(){},hide(){get('apsRetryModal').handlers['hidden.bs.modal']();}};
    const document = {getElementById:get,querySelector:()=>({content:'csrf'}),addEventListener:(k,f)=>events[k]=f,dispatchEvent:e=>dispatched.push(e.type)};
    const window = {bootstrap:{},crypto:{randomUUID:()=> 'fixed-token'}};
    vm.runInNewContext(source,{document,window,bootstrap:{Modal:{getOrCreateInstance:()=>modal}},AbortController,Event,
        setTimeout:()=>1,clearTimeout:()=>{},fetch:(url,options)=>new Promise((resolve,reject)=>calls.push({url,options,resolve,reject}))});
    events.DOMContentLoaded();
    return {calls,dispatched,get,open:(id)=>events.click({target:{closest:()=>({dataset:{email:id,diagnostic:'/diag/'+id,relance:'/post/'+id},isConnected:false})}}),
        confirm:()=>{const check=get('aps-retry-confirmation');check.checked=true;check.handlers.change();},
        submit:()=>get('aps-retry-submit').handlers.click(),close:()=>get('apsRetryModal').handlers['hidden.bs.modal']()};
}
const ok = data => ({ok:true,status:200,json:async()=>data});
const candidate = {statut:'failed',service_disponible:true,candidat_local:true,tentative:null};
test('latest diagnostic wins; explicit confirmation and one POST',async()=>{
    const e=env();e.open('a');e.open('b');assert.equal(e.calls[0].options.signal.aborted,true);
    e.calls[1].resolve(ok(candidate));await flush();
    e.calls[0].resolve(ok({...candidate,suppression_locale:true}));await flush();
    assert.equal(e.get('aps-retry-recipient').textContent,'b');assert.equal(e.get('aps-retry-submit').disabled,true);
    e.confirm();e.submit();e.submit();assert.equal(e.calls.length,3);assert.equal(e.calls[2].url,'/post/b');
    assert.equal(e.calls[2].options.headers['X-CSRF-TOKEN'],'csrf');
    assert.deepEqual(JSON.parse(e.calls[2].options.body),{confirmation:true,request_token:'fixed-token'});
    e.calls[2].resolve(ok({resultat:'reserved'}));await flush();
    assert.deepEqual(e.dispatched,['aps:relance-confirmee']);
    assert.match(e.get('aps-retry-feedback').textContent,/Livraison non confirmée/);
});
test('uncertain POST never retries and requires a new diagnostic',async()=>{
    const e=env();e.open('a');e.calls[0].resolve(ok(candidate));await flush();e.confirm();e.submit();
    e.calls[1].reject(new Error('network'));await flush();e.submit();
    assert.equal(e.calls.length,2);assert.match(e.get('aps-retry-result').textContent,/Résultat incertain/);
    assert.equal(e.get('aps-retry-submit').disabled,true);assert.deepEqual(e.dispatched,[]);
});
test('suppression and disabled service do not enable mutation',async()=>{
    for(const data of [{...candidate,suppression_locale:true},{...candidate,service_disponible:false}]){
        const e=env();e.open('a');e.calls[0].resolve(ok(data));await flush();e.confirm();e.submit();assert.equal(e.calls.length,1);
    }
});
test('recovery uses its scoped URL and no new token',async()=>{
    const e=env();e.open('a');e.calls[0].resolve(ok({...candidate,candidat_local:false,tentative:{statut:'reserved',recuperation_candidate:true,recovery_url:'/recover/3'}}));await flush();
    e.confirm();e.submit();assert.equal(e.calls[1].url,'/recover/3');assert.deepEqual(JSON.parse(e.calls[1].options.body),{confirmation:true});
    e.calls[1].resolve({ok:false,status:429,json:async()=>({resultat:'quota'})});await flush();assert.match(e.get('aps-retry-result').textContent,/Limite atteinte/);
});
