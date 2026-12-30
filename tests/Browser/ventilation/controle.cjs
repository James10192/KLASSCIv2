const assert = require('node:assert/strict');
const fs = require('node:fs');
const puppeteer = require('puppeteer-core');
const { VERSION, APP_URL, CHROME_PATH } = process.env;

async function capture(browser, width) {
    const page = await browser.newPage();
    const phone = width === 390;
    const height = phone ? 844 : 900;
    await page.setViewport({width, height, deviceScaleFactor: phone ? 2 : 1});
    // Les pages Blade et leurs dépendances de démonstration restent sur le runner.
    await page.setRequestInterception(true);
    page.on('request', req => {
        const url = req.url();
        const chemin = new URL(url).pathname;
        if(['/js/lmd-departements.js'].includes(chemin)) return req.continue({url:APP_URL+chemin});
        if (url.startsWith(APP_URL + '/') || url.startsWith('data:')) return req.continue();
        if (url.includes('bootstrap.min.css')) return req.continue({url: APP_URL+'/bootstrap-recette.css'});
        if (url.includes('alpinejs') && url.includes('cdn.min.js')) return req.continue({url: APP_URL+'/alpine-recette.js'});
        return req.abort();
    });
    const erreurs=[];
    page.on('pageerror', e=>erreurs.push(e.message));
    await page.goto(APP_URL+'/departements.html',{waitUntil:'networkidle2'});
    await page.evaluate(()=>document.fonts.ready);
    const annee=await page.$eval('.jhm-controls button[aria-pressed=true]',n=>n.textContent);
    assert.equal(annee,'2026-2027');
    const details = '.dpt-diagnostic summary';
    if (VERSION==='apres') {
        await page.click(details);
        await page.waitForSelector('.dpt-diagnostic[open] tbody tr',{visible:true,timeout:3200});
        const resume=await page.$eval(details,n=>n.innerText);
        assert.match(resume,/36 inscriptions actives en 2026-2027/);
        assert.equal(await page.$$eval('.dpt-diagnostic tbody tr',r=>r.length),2);
    } else {
        assert.equal(await page.$(details),null);
    }
    await page.evaluate(()=>window.scrollTo({top:0,behavior:'instant'}));
    const largeur=await page.evaluate(()=>document.documentElement.scrollWidth);
    assert(largeur<=width+1, 'Débordement : '+largeur);
    assert.deepEqual(erreurs,[]);
    const path='preuves/cohortes-'+width+'-'+VERSION+'.png';
    await page.screenshot({path});
    await page.close();
    return {path,width,annee,largeur};
}

(async()=>{
    const browser=await puppeteer.launch({executablePath:CHROME_PATH,args:['--no-sandbox']});
    try {
        const evidence=[];
        for(const width of [1440,390]) evidence.push(await capture(browser,width));
        fs.writeFileSync('preuves/verification.json',JSON.stringify(evidence,null,2));
    } finally {
        await browser.close();
    }
})().catch(e=>{ console.error(e);process.exitCode=1; });
