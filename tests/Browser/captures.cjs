const fs = require('node:fs');
const puppeteer = require('puppeteer-core');
const {RUNNER_TEMP:dir, CHROME_BIN, SESSION_COOKIES, PHASE} = process.env;
(async () => {
    const pages={pv:'diplomes/modeles?type=pv',authenticite:'diplomes/modeles?type=authenticite',licence:'diplomes/modeles?type=diplome',semestre:'rapports/semestre',annuel:'rapports/annuel',rentree:'rapports/rentree',registre:'diplomes',modeles:'diplomes/modeles',sessions:'diplomes/sessions',session:'diplomes/sessions/nouvelle',dossier:'diplomes/dossiers/nouveau',demandes:'diplomes/demandes',lot:'diplomes/lot',etudiant:'diplomes/mes-attestations',reglages:'settings'};
    Object.assign(pages, JSON.parse(fs.readFileSync(dir+"/demo.json")));
    for(const key in pages) pages[key]='/esbtp/'+pages[key];
    const browser = await puppeteer.launch({executablePath:CHROME_BIN});
    const report = [];
    try {
        await browser.setCookie(...JSON.parse(fs.readFileSync(SESSION_COOKIES,'utf8')));
        for (const [name,path] of Object.entries(pages)) {

            for (const width of [390,1440,320]) {
                const page = await browser.newPage();
                const errors = [];
                const item = {name,width,phase:PHASE,errors};
                report.push(item);
                try {
                    await page.setViewport({width,height:width===390?844:900,deviceScaleFactor:width===390?2:1});
                    page.on('pageerror',err=>errors.push(err.name+' '+err.message.slice(0,100)));
                    page.on('response',r=>{
                        if (!r.url().startsWith('http://127.0.0.1:8000/')) return;
                        const url = new URL(r.url());
                        if(['xhr','fetch'].includes(r.request().resourceType()) && r.status() >= 400) {
                            if(PHASE==='avant' && r.status()===500 && url.pathname==='/esbtp/reinscription/load-category/errors'){
                                item.historicalFailure = [r.status(),url.pathname];
                            } else errors.push([r.status(),url.pathname]);
                        }
                        const type = r.headers()['content-type'] || '';
                        if (/\.(css|js)$/.test(url.pathname) && (!r.ok() || !/css|javascript/.test(type))) errors.push([r.status(),url.pathname,type]);
                    });
                    const url = new URL(path,'http://127.0.0.1:8000');
                    if(url.origin !== 'http://127.0.0.1:8000') throw Error('origin');
                    const response = await page.goto(url.href,{waitUntil:'networkidle2'});
                    item.status = response.status();
                    if(item.status!==200 || new URL(page.url()).pathname!==url.pathname) throw Error('route inaccessible');
                    const later = await page.evaluateHandle(()=>[...document.querySelectorAll('button')].find(b=>b.textContent.trim()==='Plus tard' && b.getClientRects().length));
                    if(later.asElement()){
                        await later.asElement().click();
                        await page.waitForFunction(b=>!b.isConnected || !b.getClientRects().length,{},later);
                    }

                    await new Promise(resolve=>setTimeout(resolve,700));
                    for (const button of await page.$$('.modal.show button,.swal2-popup button')) {
                        if (await button.evaluate(b=>/plus tard|ignorer|fermer/i.test(b.innerText) && b.getClientRects().length)){
                            await button.click();
                            await new Promise(resolve=>setTimeout(resolve,400));
                            break;
                        }
                    }
                    await page.evaluate(()=>document.fonts.ready);
                    await page.evaluate(()=>document.querySelectorAll('details:not([open])').forEach(d=>d.dataset.closed='1'));
                    const scope='.dip-wrap,#dm-root,#rapport-pedagogique';
                    if(!await page.$(scope))continue;
                    for(const factor of [1,2]){
                        await page.evaluate(f=>{if(f===2) document.documentElement.style.setProperty('font-size','200%','important');window.scrollTo({top:0,behavior:'instant'})},factor);
                        await new Promise(r=>setTimeout(r,250));
                        const top=await page.evaluate(require('./inspect.cjs'));
                        const measures=await page.evaluate(async (scope)=>{
                            const root=document.querySelector(scope);
                            root.querySelectorAll('details').forEach(d=>d.open=true);
                            await new Promise(resolve=>setTimeout(resolve,100));
                            const nodes=[...root.querySelectorAll('button,a[href],summary,textarea,input,select,[role=button]')].filter(el=>!!el.offsetHeight&&!el.closest('[hidden],[inert]')&&getComputedStyle(el).visibility==='visible'&&el.offsetWidth>2&&!el.matches('.au-select-native'));
                            let small=new Set(),blocked=new Set(),outside=new Set(),total=0;
                            for(const el of nodes){
                                el.scrollIntoView({block:'center',behavior:'instant'});
                                const target=el.matches('input[type=checkbox]')?el.closest('label')||el:el;
                                const r=target.getBoundingClientRect(),label=el.tagName+'.'+String(el.className).split(' ')[0];
                                if(el.disabled || !el.checkVisibility() || getComputedStyle(el).pointerEvents==='none') continue;
                                if(r.width<43.9||r.height<43.9)small.add(label+' '+Math.round(r.width)+'x'+Math.round(r.height));
                                if(r.left< -1||r.right>innerWidth+1)outside.add(label);
                                const hit=document.elementFromPoint(r.left+r.width/2,r.top+r.height/2);
                                if(!target.contains(hit))blocked.add(label+' by '+hit?.className);
                                total++;
                            }
                            root.querySelectorAll('details[data-closed]').forEach(d=>d.open=false);window.scrollTo({top:document.documentElement.scrollHeight,behavior:'instant'});
                            return [total,[...small],[...outside],[...blocked]];
                        },scope);
                        console.log('AUDIT9',name,width,factor,top.overflow,JSON.stringify(measures));
                        await new Promise(r=>setTimeout(r,350));
                        await page.screenshot({path:dir+'/doc-captures/'+name+(factor===1?'-bas-':'-zoom-')+width+'-apres.png'});
                    }
                } catch(e){process.exitCode=1; console.error(name,item.status,e.message)}
                finally{await page.close()}
            }
        }
    } finally{await browser.close()}
})();
