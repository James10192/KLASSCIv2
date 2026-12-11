'use strict';
const test = require('node:test'), assert = require('node:assert/strict');
const fs = require('node:fs'), vm = require('node:vm'), path = require('node:path');
const source = fs.readFileSync(path.resolve(__dirname,'../../public/js/annonces-historique.js'),'utf8');
const flush = () => new Promise(resolve => setImmediate(resolve));
function env() {
    const nodes = new Map(), handlers = {}, calls = [];
    const node = () => ({children:[],handlers:{},hidden:false,disabled:false,textContent:'',append(...items){this.children.push(...items);},replaceChildren(...items){this.children=items;},setAttribute(){},addEventListener(k,f){this.handlers[k]=f;}});
    const get = id => {if(!nodes.has(id))nodes.set(id,node());return nodes.get(id);};
    const document = {getElementById:get,createElement:node,addEventListener:(k,f)=>handlers[k]=f};
    const window = {bootstrap:{},location:{href:'https://school.test/annonces/2',origin:'https://school.test'}};
    vm.runInNewContext(source,{document,window,bootstrap:{Modal:{getOrCreateInstance:()=>({show(){}})}},URL,AbortController,setTimeout:()=>1,clearTimeout:()=>{},fetch:(url,options)=>new Promise((resolve,reject)=>calls.push({url,options,resolve,reject}))});
    handlers.DOMContentLoaded();
    return {get,calls,open:id=>handlers.click({target:{closest:()=>({dataset:{email:id,history:'/history/'+id,events:'/events/'+id+'/ATTEMPT/list'}})}}),close:()=>get('apsHistoryModal').handlers['hidden.bs.modal']()};
}
const ok = data=>({ok:true,json:async()=>data});
const attempt = (id,number)=>({id,attempt_number:number,status:'reserved'});
test('history is lazy, events are explicitly selected, cursor pages are appended once',async()=>{
    const e=env();assert.equal(e.calls.length,0);e.open('a');
    assert.equal(e.calls.length,1);assert.equal(e.calls[0].options.cache,'no-store');
    e.calls[0].resolve(ok({tentatives:[attempt(7,1)],apres:1}));await flush();
    const more=e.get('aps-history-more');more.handlers.click();more.handlers.click();
    assert.equal(e.calls.length,2);assert.match(e.calls[1].url,/apres=1/);
    e.calls[1].resolve(ok({tentatives:[attempt(8,2)],apres:null}));await flush();
    const cards=e.get('aps-history-attempts').children;assert.equal(cards.length,2);assert.equal(more.hidden,true);
    cards[1].children.at(-1).handlers.click();assert.match(e.calls[2].url,/\/events\/a\/8\/list/);
    e.calls[2].resolve(ok({evenements:[{id:9,event:'reserved'}],apres:9}));await flush();
    e.get('aps-history-events-more').handlers.click();assert.match(e.calls[3].url,/apres=9/);
    e.calls[3].resolve(ok({evenements:[{id:10,event:'enqueued'}],apres:null}));await flush();
    assert.equal(e.get('aps-history-events').children.length,2);
});
test('late responses after switching recipients or closing do not render',async()=>{
    const e=env();e.open('a');e.open('b');assert.equal(e.calls[0].options.signal.aborted,true);
    e.calls[1].resolve(ok({tentatives:[attempt(8,2)],apres:null}));await flush();
    e.calls[0].resolve(ok({tentatives:[attempt(7,1)],apres:null}));await flush();
    assert.equal(e.get('aps-history-attempts').children.length,1);
    assert.match(e.get('aps-history-attempts').children[0].children[0].textContent,/n° 2/);
    e.get('aps-history-attempts').children[0].children.at(-1).handlers.click();e.close();
    e.calls[2].resolve(ok({evenements:[{id:9,event:'reserved'}],apres:null}));await flush();
    assert.equal(e.get('aps-history-events').children.length,0);
});
test('invalid page or failed read has explicit retry, no automatic network request',async()=>{
    const e=env();e.open('a');e.calls[0].resolve(ok({tentatives:[attempt(8,2),attempt(7,1)],apres:null}));await flush();
    assert.equal(e.get('aps-history-attempts').children.length,0);assert.equal(e.calls.length,1);
    assert.equal(e.get('aps-history-retry').hidden,false);e.get('aps-history-retry').handlers.click();
    e.calls[1].reject(new Error('network'));await flush();assert.equal(e.calls.length,2);
    assert.match(e.get('aps-history-status').textContent,/Lecture indisponible/);
});
