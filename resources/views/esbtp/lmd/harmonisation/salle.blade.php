<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Jury LMD · Projection</title>
    @include('esbtp.lmd.harmonisation.style')
    <style>
        body {margin:0;background:#f5f8fd}
        .jhm-screen {max-width:1660px;margin:auto;padding:2vw;font-size:clamp(1rem,1.85vw,2rem)}
        .jhm-screen :is(h1,h2) {font-size:1.23em}
        .jhm-screen .jhm-sheet {padding:1.4vw 2vw}
        .jhm-screen :is(td,th) {padding:.39em .6em}
        .jhm-screen td:last-child {font-weight:700;color:#033a8e}
        .jhm-screen #waiting {padding:22vh 0;text-align:center}
        .jhm-screen .jhm-hero {padding:1em}
        .jhm-screen .jhm-hero p {font-size:.82em}
        @media(max-width:650px) {.jhm-screen {padding:.75rem}.jhm-screen .jhm-sheet{padding:.75rem}.jhm-screen :is(th,td){padding:.24em .35em;line-height:1.25}}
        @media print {#screen {display:none}}
    </style>
</head>
<body>
<main id="screen" class="jhm jhm-screen jhm-stack">
    <header class="jhm-hero jhm-bar">
        <div><h1 id="title">Jury LMD</h1><p>Simulation non publiée</p></div>
        <button class="jhm-btn" id="full">Plein écran</button>
    </header>
    <section class="jhm-sheet jhm-stack" aria-live="polite" id="content">
        <p id="waiting">Connexion à la salle…</p>
    </section>
</main>
<script>
(() => {
    let url = @js($url);
    const base = url.slice(0, url.lastIndexOf('/', url.lastIndexOf('/') - 1));
    const token = location.hash.slice(1);
    let room, pending = null;
    if (/^[a-f0-9-]{36}$/i.test(token) && typeof BroadcastChannel === 'function') {
        room = new BroadcastChannel('jury-' + token);
        room.onmessage = ({data}) => {
            if (data?.type !== 'salle' || typeof data.nonce !== 'string') return;
            if (data.jury !== null && (!Number.isSafeInteger(data.jury) || data.jury <= 0)) return;
            hide();
            // Une nouvelle classe doit d’abord retourner une pause authentifiée.
            blocked = true;
            pending = data.nonce;
            url = data.jury ? base + '/' + data.jury + '/projection' : null;
            if (!url) return acknowledge();
            history.replaceState(null, '', base + '/' + data.jury + '/salle#' + token);
            poll();
        };
    }
    function acknowledge() {
        if (pending) room.postMessage({type:'accuse', nonce:pending});
        pending = null;
    }
    const title = document.getElementById('title');
    const full = document.getElementById('full');
    const content = document.getElementById('content');
    const number = new Intl.NumberFormat('fr-FR',{minimumFractionDigits:2,maximumFractionDigits:2});
    const fmt = n => n == null ? '—' : number.format(n);
    const node = (tag,text) => {
        const el=document.createElement(tag);
        if (text!=null) el.textContent=text;
        return el;
    };
    const table = (head,records) => {
        const wrapper=node('div'), el=node('table');
        wrapper.className='jhm-scroll';
        const row = (parent,tag,values) => {
            const tr=parent.insertRow();
            values.forEach((v,i)=>{
                const cell=node(tag,v);
                if (i) cell.className='jhm-num';
                tr.append(cell);
            });
        };
        row(el.createTHead(),'th',head);
        const body=el.createTBody();
        records.forEach(record=>row(body,'td',record));
        wrapper.append(el);
        return wrapper;
    };
    let last='', timer, controller, blocked=false;
    function mask(message) {
        last='';
        title.textContent='Jury LMD';
        const status=node('h2', message);
        status.id='waiting';
        content.replaceChildren(status);
    }
    function render(data) {
        if (last===JSON.stringify(data)) return;
        const {mode,dossiers,ligne,libelle}=data;
        if (mode==='pause') {
            mask('Projection suspendue');
            blocked=false;
            acknowledge();
        } else if (blocked) {
            mask('Liaison rétablie. Activez la pause puis reprenez la projection.');
            return;
        } else if (mode==='dossier') {
            const d=dossiers[0], r=ligne.resultat;
            const caption=node('div',r.matiere+' · '+ligne.composante.toUpperCase()+' '+fmt(r.avant)+' → '+fmt(r.apres)+' (+'+fmt(r.points)+')');
            caption.className='jhm-info';
            content.replaceChildren(
                node('h2',d.code+' · S'+ligne.semestre+' · '+r.ue),caption,
                table(['Résultat','Avant','Simulé'],[
                    ['Matière', fmt(r.avant_matiere),fmt(r.moyenne_matiere)],
                    ['Moyenne UE',fmt(r.avant_ue),fmt(r.moyenne_ue)],
                    ['Semestre '+ligne.semestre,fmt(d.semestres[ligne.semestre]),fmt(r.moyenne_semestre)],
                    ['Moyenne du jury',fmt(d.moyenne),fmt(r.moyenne)],
                    ['Crédits', (d.credits??'—')+' / '+d.attendus,(r.credits??'—')+' / '+d.attendus]
                ]),node('strong','Décision proposée · '+(r.decision || 'À vérifier').replaceAll('_',' ')));
        } else if (mode==='tableau') {
            const semestres=Array.from(new Set(dossiers.flatMap(d=>Object.keys(d.semestres || {})))).sort((a,b)=>a-b);
            content.replaceChildren(table(['Dossier',...semestres.map(s=>'S'+s),'Moyenne','Crédits'],
                dossiers.map(d=>[d.code,...semestres.map(s=>fmt(d.semestres[s])),fmt(d.moyenne),(d.credits??'—')+' / '+d.attendus])));
        } else throw Error();
        title.textContent=libelle || 'Jury LMD';
        last=JSON.stringify(data);
    }
    function hide() {
        clearTimeout(timer);
        controller?.abort();
        controller=null;
        mask('Projection suspendue');
    }
    async function poll() {
        if(document.hidden || !url) return;
        const current=controller=new AbortController();
        const timeout=setTimeout(()=>current.abort(),5000);
        let delay=1500;
        try {
            const response=await fetch(url,{cache:'no-store',signal:current.signal,headers:{Accept:'application/json'}});
            if(!response.ok || response.redirected) throw Error();
            const data=await response.json();
            if (!document.hidden && current===controller) render(data);
        } catch {
            if (!document.hidden && current===controller) {
                mask('Connexion interrompue · Projection suspendue');
                blocked=true; delay=4000;
            }
        } finally {
            clearTimeout(timeout);
            if (!document.hidden && current===controller) timer=setTimeout(poll,delay);
        }
    }
    full.hidden=!document.fullscreenEnabled;
    full.onclick=()=>document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen();
    document.onfullscreenchange=()=>full.textContent=document.fullscreenElement?'Quitter le plein écran':'Plein écran';
    document.addEventListener('visibilitychange',()=>document.hidden?hide():poll());
    window.addEventListener('pagehide',hide);
    window.addEventListener('pageshow',e=>{if(e.persisted && !controller) poll();});
    window.addEventListener('offline',()=>{hide(); blocked=true; mask('Connexion interrompue · Projection suspendue');});
    window.addEventListener('online',()=>{if(!controller) poll();});
    poll();
})();
</script>
</body>
</html>
