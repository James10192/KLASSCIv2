const fs = require('node:fs');
const puppeteer = require('puppeteer-core');
const {RUNNER_TEMP:dir, CHROME_BIN, SESSION_COOKIES, PHASE} = process.env;
(async () => {
    const pages = JSON.parse(fs.readFileSync(dir+'/routes-recette.json','utf8'));
    const browser = await puppeteer.launch({executablePath:CHROME_BIN});
    const report = [];
    try {
        await browser.setCookie(...JSON.parse(fs.readFileSync(SESSION_COOKIES,'utf8')));
        for (const [name,path] of Object.entries(pages)) {
            if (name !== 'esbtp.inscriptions.show') continue;
            if(PHASE === 'avant' && name === 'esbtp.academic-references.index') {
                report.push({name,phase:PHASE,absent:'Route introduite par #2033'});
                continue;
            }
            const finance = /suivi-classes|inscriptions\.show/.test(name);
            if (PHASE === 'avant-finance' && !finance || PHASE === 'avant' && finance) continue;
            for (const width of [390,768,1024,1440]) {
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
                    if(PHASE==='apres' && name==='esbtp.reinscription.index') {
                        await page.waitForFunction(()=>[...document.querySelectorAll('td .text-muted')].some(el=>el.textContent.trim()==='Non disponible' && el.getClientRects().length),{timeout:8000});
                    }
                    if (name === 'esbtp.inscriptions.show' && ['avant-caisse', 'apres'].includes(PHASE)) {
                        await page.waitForFunction(() => [...document.querySelectorAll('.financial-stat-extra, .financial-table-desktop small')].some(el =>
                            el.getClientRects().length && el.textContent.includes('Trop-perçu')), {timeout: 7000});
                        const rappel = await page.evaluateHandle(() => [...document.querySelectorAll('button')].find(el =>
                            el.textContent.trim()==='Rappeler plus tard' && el.getClientRects().length));
                        if (rappel.asElement()) {
                            await rappel.asElement().click();
                            await page.waitForFunction(b => !b.isConnected || !b.getClientRects().length, {}, rappel);
                        }
                        const trouve = await page.evaluate(() => {
                            const bouton = [...document.querySelectorAll('[data-remboursement]')].find(el => el.offsetWidth);
                            const etiquette = [...document.querySelectorAll('.financial-stat-extra, .financial-table-desktop small')].find(el =>
                                el.offsetWidth && el.textContent.includes('Trop-perçu'));
                            (bouton || etiquette)?.scrollIntoView({block:'center',behavior:'instant'});
                            return Boolean(bouton);
                        });
                        if (!trouve) throw Error('Action de restitution incohérente');
                        await page.screenshot({path:dir+'/doc-captures/'+PHASE+'-caisse-'+width+'.png'});
                        if (trouve) {
                            const bouton = await page.evaluateHandle(() =>
                                [...document.querySelectorAll('[data-remboursement]')].find(el => el.offsetWidth));
                            await bouton.asElement().click();
                            await page.waitForSelector('dialog[open] input[name=paiement_id]', {visible:true,timeout:7000});
                            item.dialogue = await page.evaluate(() => {
                                const fiche = document.querySelector('dialog[open]');
                                return {largeur:fiche.clientWidth, contenu:fiche.scrollWidth,
                                    montant:fiche.querySelector('input[name=montant]').value};
                            });
                            if (item.dialogue.contenu > item.dialogue.largeur + 1 || Number(item.dialogue.montant)!==(PHASE==='apres'?4000:10000)) {
                                errors.push('Montant ou largeur du dialogue incorrect');
                            }
                            await page.screenshot({path:dir+'/doc-captures/'+PHASE+'-remise-'+width+'.png'});
                            await page.keyboard.press('Escape');
                        }
                    }
                    item.overflow = await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth);
                    await page.screenshot({path:dir+'/doc-captures/'+PHASE+'-'+name+'-'+width+'.png'});
                    if(name==='esbtp.reinscription.index'){
                        await page.evaluate(()=>{
                            const target=[...document.querySelectorAll('td .text-muted, h5')].find(el=>
                                ['Non disponible','Erreur de chargement'].includes(el.textContent.trim()) && el.getClientRects().length);
                            if(!target) throw Error('Etat de la catégorie non visible');
                            target.scrollIntoView({block:'center',inline:'center',behavior:'instant'});
                        });
                        await page.screenshot({path:dir+'/doc-captures/'+PHASE+'-resultat-'+width+'.png'});
                    }
                } catch(err) {
                    if (name === 'esbtp.inscriptions.show') {
                        item.fiche = await page.evaluate(() => ({
                            finance: Boolean(document.querySelector('#inscription-financial-section')),
                            actions:document.querySelectorAll('[data-remboursement]').length,
                            soldes:[...document.querySelectorAll('.financial-stat-extra')].map(el => el.textContent.trim().slice(0,40))
                        })).catch(()=>null);
                    }
                    errors.push(err.message.slice(0,120));
                } finally {
                    console.log(JSON.stringify(item));
                    await page.close();
                }
            }
        }
    } finally {
        fs.writeFileSync(dir+'/doc-captures/'+PHASE+'.json',JSON.stringify(report,null,2));
        await browser.close();
    }
    if(report.some(r=>r.errors?.length || r.overflow>1)) process.exitCode=1;
})().catch(err=>{console.error(err);process.exitCode=1;});
