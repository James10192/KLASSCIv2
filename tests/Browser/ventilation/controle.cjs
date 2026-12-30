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
        if (url.includes('annee_universitaire_id=')) return req.respond({status:200,contentType:'text/html',body:'<p>Données de démonstration</p>'});
        const chemin = new URL(url).pathname;
        if(['/js/preparation-jury.js','/js/jurys-index.js'].includes(chemin)) return req.continue({url:APP_URL+chemin});
        if (url.startsWith(APP_URL + '/') || url.startsWith('data:')) return req.continue();
        if (url.includes('bootstrap.min.css')) return req.continue({url: APP_URL+'/bootstrap-recette.css'});
        if (url.includes('alpinejs') && url.includes('cdn.min.js')) return req.continue({url: APP_URL+'/alpine-recette.js'});
        return req.abort();
    });
    await page.goto(APP_URL+'/jurys.html',{waitUntil:'networkidle2'});
    await page.evaluate(()=>document.fonts.ready);
    const demandes=[];
    if(!await page.$('#prj-dialog')) throw Error('Dialogue absent du gabarit');
    if(!await page.$('body > #prj-dialog')) await page.addScriptTag({url:APP_URL+'/js/preparation-jury.js'});
    page.on('request', r=>{
        if(r.url().includes('annee_universitaire_id=')) demandes.push(r.url());
    });
    await page.evaluate(async()=>{
        const dialogue = document.querySelector('#prj-dialog');
        dialogue.dataset.url = new URL(dialogue.dataset.url).pathname;
        const html=await (await fetch('/registre.html')).text();
        const autre=new DOMParser().parseFromString(html,'text/html');
        const cle='[data-juy-registre]';
        document.querySelector(cle).replaceWith(autre.querySelector(cle));
    });
    await page.$eval('[data-prj-ouvrir]', button=>button.click());
    await page.waitForSelector('dialog[open]', {timeout:4500});
    await page.waitForSelector('dialog [data-prj-liste] p',{timeout:5000});
    const annee=await page.$eval('dialog select[name="annee_universitaire_id"]',n=>n.value);
    assert.equal(annee, VERSION==='avant'?'1':'2');
    assert.equal(demandes.length,1);
    assert.equal(new URL(demandes[0]).searchParams.get('annee_universitaire_id'),annee);
    const path='preuves/annee-'+width+'-'+VERSION+'.png';
    await page.screenshot({path});
    await page.close();
    return {path,width,annee,demandes};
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
})().catch(err=>{ console.error(err.message);process.exitCode=1; });
