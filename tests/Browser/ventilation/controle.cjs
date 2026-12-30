const assert = require('node:assert/strict');
const fs = require('node:fs');
const puppeteer = require('puppeteer-core');
const { VERSION, APP_URL, CHROME_PATH } = process.env;

async function capture(browser, pageName, width, selector) {
    const page = await browser.newPage();
    const phone = width === 390;
    const height = phone ? 844 : 900;
    await page.setViewport({width, height, deviceScaleFactor: phone ? 2 : 1});
    // Les pages Blade et leurs dépendances de démonstration restent sur le runner.
    await page.setRequestInterception(true);
    page.on('request', req => {
        const url = req.url();
        if (url.startsWith(APP_URL + '/') || url.startsWith('data:')) return req.continue();
        if (url.includes('bootstrap.min.css')) return req.continue({url: APP_URL+'/bootstrap-recette.css'});
        if (url.includes('alpinejs') && url.includes('cdn.min.js')) return req.continue({url: APP_URL+'/alpine-recette.js'});
        return req.abort();
    });
    const source = pageName === 'jurys' && VERSION === 'apres' ? pageName : pageName+'-'+VERSION;
    await page.goto(APP_URL+'/'+source+'.html', {waitUntil:'networkidle2'});
    await page.evaluate(()=>document.fonts.ready);
    await page.waitForSelector(selector,{visible:true,timeout:5500});
    const display = await page.$eval(selector, node => {
        const zone = node.getBoundingClientRect();
        const y = Math.max(0, window.scrollY + zone.top - 28);
        window.scrollTo({top:y, behavior:'instant'});
        return {width:innerWidth, right:Math.round(zone.right), left:Math.round(zone.left),
            top:Math.round(node.getBoundingClientRect().top), scroll:document.documentElement.scrollWidth};
    });
    if (pageName === 'jurys') {
        const hasDepartment = await page.$('.juy-filters select[name="departement_id"]');
        assert.equal(Boolean(hasDepartment), VERSION === 'apres');
    }
    if (pageName === 'suivi-classes') {
        const title = await page.$eval(selector, n=>n.innerText);
        assert.match(title,/675\s*000/);
        assert.equal(title.includes('Reste annuel'), VERSION === 'apres');
    }
    if (pageName === 'suivi-categories' && VERSION==='apres') {
        assert(display.right <= width, JSON.stringify(display));
        assert(await page.$$eval('.category-card', nodes=>nodes.every(n=>n.scrollWidth<=n.clientWidth+1)));
    }
    if (pageName==='suivi-categories' && phone) {
        // Le défilement par défaut de Chromium recentre une grille trop large.
        await page.evaluate(()=>window.scrollTo({left:0,behavior:'instant'}));
    }
    const path='preuves/'+pageName+'-'+width+'-'+VERSION+'.png';
    await page.screenshot({path});
    await page.close();
    return {path, ...display};
}

(async()=>{
    const browser=await puppeteer.launch({executablePath:CHROME_PATH,args:['--no-sandbox']});
    const evidence=[];
    try {
        for(const [key,target] of [['suivi-classes','.sfc-hero'],['suivi-categories','.categories-grid'],['jurys','.juy-hero']]){
            for (const width of [1440,390]) {
                const report=await capture(browser,key,width,target);
                console.log(report);
                evidence.push(report);
            }
        }
        fs.writeFileSync('preuves/verification.json',JSON.stringify(evidence,null,2));
    } finally {
        await browser.close();
    }
})().catch(err=>{ console.error(err.message);process.exitCode=1; });
