const fs = require('node:fs');
const puppeteer = require('puppeteer-core');
const {RUNNER_TEMP:dir, CHROME_BIN, SESSION_COOKIES, PHASE} = process.env;
(async () => {
    const pages={modeles:'diplomes/modeles',pv:'diplomes/modeles?type=pv',jury:JSON.parse(fs.readFileSync(dir+'/demo.json')).jury};
    for(const key in pages) pages[key]='/esbtp/'+pages[key];
    const browser = await puppeteer.launch({executablePath:CHROME_BIN});
    const report = [];
    try {
        await browser.setCookie(...JSON.parse(fs.readFileSync(SESSION_COOKIES,'utf8')));
        for (const [name,path] of Object.entries(pages)) {
            for (const width of [390,1440]) {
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
                    console.log(name,PHASE,await page.title());
                    console.log(name,width,await page.evaluate(()=>[document.body.scrollWidth,document.querySelector('h1,h2')?.innerText]));
                    if(name==='inscriptions'){
                        await page.$eval('#inscriptions-filter-form',el=>window.scrollBy(0,el.getBoundingClientRect().top-96));
                        await new Promise(resolve=>setTimeout(resolve,650));
                    }
                    await page.screenshot({path:dir+'/doc-captures/'+name+'-'+width+'-'+(PHASE==='apres'?'apres':'avant')+'.png'});
                    if(['modeles','pv'].includes(name) && PHASE==='apres'){
                        for(const [key,action] of [['help','aide'],['tour','guide']]){
                            await page.click('[data-page-'+key+'-open]');
                            await page.waitForSelector('#dm-guide[open]',{timeout:2500});
                            if (key==='help' && await page.evaluate(()=>document.querySelector('#dm-guide').innerText.includes('Tester le CEV') !== !!document.querySelector('#dm-view [name="simulation"]')?.getClientRects().length)) throw Error('Action CEV incohérente');
                            await page.screenshot({path:dir+'/doc-captures/'+(name==='pv'?'pv-':'')+action+'-'+width+'-apres.png'});
                            await page.keyboard.press('Escape');
                            await page.waitForSelector('#dm-guide[open]',{hidden:true,timeout:2500});
                        }
                    }
                } catch(e){console.error(name,item.status,e.message);process.exitCode=1}
                finally{await page.close()}
            }
        }
    } finally{await browser.close()}
})();
