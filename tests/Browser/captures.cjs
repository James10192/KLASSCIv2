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

            if(PHASE==='avant'&&!['semestre','annuel','rentree'].includes(name))continue;
            for (const width of [390,1440,320,768]) {
                const page = await browser.newPage();
                const errors = [];
                await page.evaluateOnNewDocument(()=>{
                    window.addEventListener('pagereveal',e=>console.log('REVEAL',!!e.viewTransition,location.pathname,matchMedia('(max-width: 991.98px)').matches));
                });
                page.on('console',m=>{if(m.text().startsWith('REVEAL'))console.log(m.text())});
                const item = {name,width,phase:PHASE,errors};
                report.push(item);
                try {
                    await page.setViewport({width,height:width===390?844:900,deviceScaleFactor:width===390?2:1});
                    page.on('pageerror',err=>errors.push([err.name,err.message.slice(0,120),String(err.stack).split('\n').slice(1,3).map(x=>x.split('?')[0].slice(0,150))]));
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
                    const snap=async(key,selector)=>{
                        if(selector)await page.$eval(selector,el=>el.scrollIntoView({block:'start',behavior:'instant'}));
                        if(selector)await page.evaluate(()=>window.scrollBy({top:-90,behavior:'instant'}));
                        await new Promise(r=>setTimeout(r,390));
                        const stats=await page.evaluate(()=>[document.documentElement.scrollWidth, ...[...document.querySelectorAll('.rp-matrix')].filter(e=>e.offsetWidth).map(e=>e.scrollWidth-e.parentElement.clientWidth)]);
                        console.log('ECRAN',key,width,JSON.stringify(stats),JSON.stringify(errors));
                        if(key==='lot-selection' && !await page.$eval('input[name="selection[]"]',e=>e.checked))throw Error('Case non cochée');
                        if(stats[0]>width+1||errors.length||(PHASE==='apres'&&width<=768&&stats.slice(1).some(dx=>dx>1)))process.exitCode=1;
                        await page.screenshot({path:dir+'/doc-captures/'+key+'-'+width+'-'+PHASE+'.png'});
                    };
                    if(name==='registre'){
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
                        await page.click('[name=statut][value=pret]');
                        await page.waitForFunction(()=>location.search.includes('statut=pret') && document.querySelectorAll('.dip-record').length===1,{timeout:4000});
                        await snap('admis','.dip-record');
                        await Promise.all([page.waitForNavigation({waitUntil:'networkidle2'}),page.click('.dip-record a')]);
                        await page.waitForSelector('.dip-parcours',{timeout:5000});
                        await snap('eligible');
                    }
                    if(name==='lot'){
                        await page.waitForSelector('input[name="selection[]"]',{timeout:2000});
                        await page.click('input[name="selection[]"]');
                        await snap('lot-selection','input[name="selection[]"]');
                    }
                    if(['annuel','rentree'].includes(name)){
                        await page.focus('.rp-views input:checked');await page.keyboard.press('ArrowRight');
                        await page.waitForSelector('#rp-detail',{visible:true,timeout:2000});
                        await snap(name+'-classes','#rp-detail .rp-matrix');
                    }
                    if(name==='semestre'){
                        await page.waitForSelector('.rp-mean',{timeout:2000});
                        await snap('synthese','.rp-overview');
                        await snap('classes','#rp-principal .rp-matrix');
                        await snap('matieres','#rp-principal details .rp-matrix');
                        await page.type('#rp-principal [data-rp-search]','Urbanisme');
                        await page.waitForFunction(()=>document.querySelectorAll('#rp-principal details tbody tr:not([hidden])').length===1,{timeout:3000});
                        await snap('recherche','#rp-principal .rp-filter');
                        await page.click('#rp-annee .rp-control:nth-child(2) .au-select-trigger');
                        await page.waitForSelector('[data-option-value=semestre2]',{visible:true,timeout:2500});
                        await page.click('[data-option-value=semestre2]');
                        await page.click('.rp-submit');
                        await page.waitForFunction(()=>location.search.includes('periode=semestre2')&&document.querySelector('#rp-principal h2').textContent.includes('Semestre 2'),{timeout:5000});
                        await snap('deuxieme','#rp-principal');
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

                    if(['annuel','rentree','semestre'].includes(name)){
                        await page.focus('.rp-views input[value=principal]');
                        await page.keyboard.press('Space');
                        for(const key of ['detail','calcul']){
                            await page.keyboard.press('ArrowRight');
                            await page.waitForSelector('#rp-'+key,{visible:true,timeout:2000});
                            await snap(name+'-'+key,'.rp-views');
                        }
                    }
                    if(errors.length)throw Error(JSON.stringify(errors));
                    console.log('CAS OK',PHASE,name,width);
                } catch(e){process.exitCode=1; console.error(name,item.status,e.message)}
                finally{await page.close()}
            }
        }
    } finally{await browser.close()}
})();
