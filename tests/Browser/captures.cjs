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
                    if(name==='reglages'){
                       await page.$eval('#diplome-validation-mode',el=>el.scrollIntoView({block:'center'}));
                       await new Promise(resolve=>setTimeout(resolve,700));
                    }
                    const [w,h] = await page.evaluate(()=>[document.documentElement.scrollWidth, document.querySelector('.rdx-hero,.dip-hero')?.offsetHeight]);
                    console.log('VISUEL',name,width,w,h,errors.length);
                    if(['modeles','pv','authenticite','licence'].includes(name) && width<500 && await page.$eval('.dm-header',el=>el.offsetHeight)>300) throw Error('Bandeau surdimensionné');
                    if(w>width+1) console.log('LARGEUR',await page.evaluate(()=>Array.from(document.querySelectorAll('.settings-page-premium *')).filter(e=>e.getBoundingClientRect().right>innerWidth+1&&e.offsetWidth&&!e.closest('.nav-tabs')).map(e=>e.tagName+'.'+e.className+' '+e.offsetWidth).slice(0,15).join('|')));
                    if(w>width+1||errors.length) process.exitCode=1;
                    console.log(name,width,await page.evaluate(()=>[document.body.scrollWidth,document.querySelector('h1,h2')?.innerText]));
                    await page.screenshot({path:dir+'/doc-captures/'+name+'-'+width+'-'+(PHASE==='apres'?'apres':'avant')+'.png'});
                    if(['annuel','rentree','semestre'].includes(name)){
                        if(!await page.evaluate(()=>document.querySelector('#rapport-pedagogique').textContent.includes('46'))) throw Error('Effectif attendu 46 absent');
                        if(width<500){
                            const metrics=await page.$$eval('.rp-views span,#rp-annee .au-select-value',els=>els.map(el=>[el.innerText,el.scrollWidth-el.clientWidth,el.offsetHeight]));
                            console.log('LIBELLES',name,width,JSON.stringify(metrics));
                            if(metrics.some(([,dx])=>dx>1))throw Error('Libellé trop large');
                        }
                        await page.focus('.rp-views input:checked');
                        for(const key of ['detail','calcul']){
                           await page.keyboard.press('ArrowRight');
                           await page.waitForSelector('#rp-'+key,{visible:true,timeout:2000});
                           await page.screenshot({path:dir+'/doc-captures/'+name+'-'+key+'-'+width+'-apres.png'});
                        }
                        console.log('RAPPORT OK',name,width);
                    }
                    if(name==='registre'){
                        console.log('PREMIER',width,await page.$eval('.dip-record',el=>el.getBoundingClientRect().top));
                        if(width<500){
                           await page.click('.reg-toggle');
                           await page.waitForSelector('#reg-actions a',{visible:true,timeout:2000});
                           await page.screenshot({path:dir+'/doc-captures/actions-'+width+'-apres.png'});
                           await page.click('.reg-toggle');
                           await page.waitForSelector('#reg-actions',{hidden:true,timeout:2000});
                        }
                        await page.click('input[name="statut"][value="correction"]');
                        await page.waitForFunction(()=>location.search.includes('statut=correction') && document.querySelectorAll('.dip-record').length===2,{timeout:4000});
                        await page.screenshot({path:dir+'/doc-captures/corrections-'+width+'-apres.png'});
                        await page.click('input[name="statut"][value="pret"]');
                        await page.waitForFunction(()=>location.search.includes('statut=pret') && !document.querySelector('.dip-record'),{timeout:4000});
                        await page.click('input[name="statut"][value=""]');
                        await page.waitForFunction(()=>document.querySelectorAll('.dip-record').length===7,{timeout:4000});
                        console.log('ETAPE recherche'); await page.type('input[name=q]','DOC-DEMO-001');
                        await page.keyboard.press('Enter');
                        await page.waitForFunction(()=>document.querySelectorAll('.dip-record').length===1,{timeout:4000});
                        console.log('ETAPE effacer'); await page.click('[data-reg-clear]');
                        await page.waitForFunction(()=>document.querySelectorAll('.dip-record').length===7 && !document.querySelector('input[name=q]').value,{timeout:4000});
                        console.log('ETAPE panne'); await page.setOfflineMode(true);
                        await page.click('input[name="statut"][value="correction"]');
                        await page.waitForFunction(()=>document.querySelector('input[name=statut]:checked')?.value==='' && document.body.innerText.includes('Chargement impossible'),{timeout:4000});
                        console.log('ETAPE reprise'); await page.setOfflineMode(false);
                        await page.click('input[name="statut"][value="correction"]');
                        await page.waitForFunction(()=>document.querySelectorAll('.dip-record').length===2,{timeout:4000});
                        console.log('FILTRES OK',width);
                    }
                    if(['reglages','licence','authenticite'].includes(name)){
                        const trigger = name==='reglages'?'.settings-diplomes .au-select-trigger':'#dm-form .au-select-trigger[aria-label="Style"]';
                        await page.$eval(trigger,b=>b.scrollIntoView({block:'center'}));
                        await new Promise(r=>setTimeout(r,700));
                        await page.focus(trigger);
                        await page.keyboard.press('ArrowDown');
                        await page.waitForSelector(trigger+'[aria-expanded="true"]',{timeout:2200});
                        await new Promise(r=>setTimeout(r,400));
                        await page.screenshot({path:dir+'/doc-captures/menu-'+name+'-'+width+'-apres.png'});
                        await page.keyboard.press('Escape');
                        await page.waitForSelector(trigger+'[aria-expanded="false"]',{timeout:2200});
                        if(name!=='reglages'){
                            await page.$eval('[data-dm-apply]',b=>b.click());
                            await page.$eval('#dm-accept',b=>b.click());
                            await new Promise(r=>setTimeout(r,300));
                            if(!await page.evaluate(()=>[...document.querySelectorAll('#dm-form .dm-choice select')].every(s=>s.closest('.au-select').querySelector('.au-select-value').textContent.trim()===s.selectedOptions[0].textContent.trim()))) throw Error('choix désynchronisé');
                        }
                        if(errors.length) throw Error('erreur interaction '+errors.length);
                        console.log('MENU OK',name,width);
                    }
                    if(['pv','authenticite','licence'].includes(name)){
                        await page.evaluate(()=>{
                           for (const [key,value] of [['format','Letter'],['orientation','landscape']]){
                              const e=document.querySelector('[name="config['+key+']"]');
                              e.value=value;
                              e.dispatchEvent(new Event('input',{bubbles:true}));
                           }
                           if(document.querySelector('#dm-paper').textContent!=='Lettre US · Paysage'||getComputedStyle(document.querySelector('.dm-sheet')).aspectRatio.replace(/ /g,'')!=='22/17') throw Error('format non actualisé');
                           const t=document.querySelector('[name="config[titre]"]');
                           t.value='Exemple';
                           t.dispatchEvent(new Event('input',{bubbles:true}));
                           if(document.querySelector('[data-dm-text="titre"]').textContent!=='Exemple') throw Error('titre non actualisé');
                        });
                    }
                    if(name==='modeles' && PHASE==='apres'){
                        for(const [key,action] of [['help','aide'],['tour','guide']]){
                            await page.click('[data-page-'+key+'-open]');
                            await page.waitForSelector('#dm-guide[open]',{timeout:2500});
                            await page.screenshot({path:dir+'/doc-captures/'+action+'-'+width+'-apres.png'});
                            await page.keyboard.press('Escape');
                            await page.waitForSelector('#dm-guide[open]',{hidden:true,timeout:2500});
                        }
                    }
                } catch(e){process.exitCode=1; console.error(name,item.status,e.message)}
                finally{await page.close()}
            }
        }
    } finally{await browser.close()}
})();
