const {test} = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const {randomUUID} = require('node:crypto');

const base = 'https://test.invalid/harmonisation';
const roomView = fs.readFileSync('resources/views/esbtp/lmd/harmonisation/salle.blade.php','utf8')
    .split('<script>')[1].split('</script>')[0]
    .replace('@js($url)', JSON.stringify(base+'/4/projection'));
const operator = fs.readFileSync('public/js/lmd-salle.js','utf8');
const flush = () => new Promise(resolve => setImmediate(resolve));

function fixture() {
    const channels = new Set(), messages = [], store = new Map(), reads = [], timers = new Set();
    const noop = () => {};
    class Channel {
        constructor(name) { this.name = name; channels.add(this); }
        close() { channels.delete(this); }
        postMessage(data) {
            messages.push(data);
            for (const c of channels) {
                if (c.name === this.name && c !== this) c.onmessage?.({data});
            }
        }
    }
    const context = {
        crypto:{randomUUID}, BroadcastChannel:Channel,
        sessionStorage:{getItem:key=>store.get(key), setItem:(k,v)=>store.set(k,v)},
        setTimeout(fn,ms){const timer = {fn,ms}; timers.add(timer); return timer;},
        clearTimeout:t=>timers.delete(t),
        location:{assign:url=>context.destination=url},
    };
    context.window=context;
    vm.runInNewContext(operator, context);
    const agent = Object.assign(context.salleJury(), {
        base, etat:{jury_id:9, version:2, pilote:17},
        ask:(q,accept)=>accept(), run:fn=>context.task=fn(),
        request:async(path,payload)=>{context.action=payload.mode;return {version:3};}
    });
    const link={};
    agent.prepare(link,base+'/4');
    const title={}, content={replaceChildren(child){content.text=child.textContent;}};
    const doc={getElementById:id=>({title,content}[id]??{}),createElement:()=>({}), addEventListener:noop};
    const listeners={};
    const room={
        location:new URL(link.href), document:doc, history:{replaceState:noop}, window:{addEventListener:(type,listener)=>listeners[type]=listener},
        setTimeout:context.setTimeout, clearTimeout:context.clearTimeout, AbortController, BroadcastChannel:Channel,
        fetch:(url,config)=>new Promise(resolve=>reads.push({
            url, signal:config.signal, respond:(data,ok=true)=>resolve({ok,json:async()=>data}),
        })),
    };
    vm.runInNewContext(roomView,room);
    return {context,agent,reads,messages,content,title,timers,doc,listeners};
}

test('passage de classe : arrêt puis pause vérifiée, sans retransmettre le dossier',async()=>{
    const {context,agent,reads,messages,content,title,timers}=fixture();
    agent.leaveRoom();
    await context.task;
    assert.equal(context.action,'stop');
    assert.equal(context.destination,base);
    assert.equal(reads[0].signal.aborted,true);
    assert.equal(content.text,'Projection suspendue');
    agent.attach();
    await flush();
    assert.equal(context.action,'pause');
    assert.equal(reads[1].url,base+'/9/projection');
    assert.match(agent.notice,/Connexion/);
    reads[1].respond({mode:'pause',libelle:'Jury 9'});
    await flush();
    await context.task;
    assert.match(agent.notice,/relié/);
    assert.equal(title.textContent,'Jury 9');
    reads[0].respond({mode:'pause',libelle:'Ancien jury'});
    await flush();
    assert.equal(title.textContent,'Jury 9');
    assert.deepEqual(messages.map(m=>m.type),['salle','accuse','salle','accuse']);
    assert.deepEqual(Object.keys(messages[2]).sort(),['jury','nonce','type']);
    assert.deepEqual([...timers].map(t=>t.ms),[1500]);
});

test('aucune confirmation si le périmètre est refusé ou si la projection n’est pas en pause',async()=>{
    for (const ok of [false,true]) {
        const {agent,context,reads,messages,content,timers}=fixture();
        agent.attach();
        await flush();
        reads[1].respond({mode:'tableau',libelle:'Autre jury'},ok);
        await flush();
        assert.match(content.text,/suspendue|pause/);
        assert.equal(messages.length,1);
        [...timers].find(t=>t.ms===6500).fn();
        await context.task;
        assert.match(agent.notice,/non confirmé/);
    }
});

test('un refus serveur au départ interdit la navigation et la commande de salle',async()=>{
    const {agent,context,messages}=fixture();
    agent.request=async()=>{throw Error('409');};
    agent.leaveRoom();
    await assert.rejects(context.task,/409/);
    assert.equal(context.destination,undefined);
    assert.equal(messages.length,0);
});

test('la reconnexion reprend la lecture une seule fois et bloque tout dossier avant pause',async()=>{
    const {listeners,reads,timers,content,title}=fixture();
    listeners.offline();
    assert.equal(reads[0].signal.aborted,true);
    listeners.online();
    listeners.online();
    assert.equal(reads.length,2);
    reads[0].respond({mode:'pause',libelle:'Avant coupure'});
    reads[1].respond({mode:'tableau',libelle:'Ne pas projeter'});
    await flush();
    assert.match(content.text,/Activez la pause/);
    assert.equal(title.textContent,'Jury LMD');
    const next=[...timers].find(t=>t.ms===1500);
    next.fn();
    reads[2].respond({mode:'pause',libelle:'Reprise'});
    await flush();
    assert.equal(title.textContent,'Reprise');
    assert.equal(content.text,'Projection suspendue');
});
