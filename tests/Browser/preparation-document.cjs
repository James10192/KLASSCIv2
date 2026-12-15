// Sur un dossier de test anonymisé avec les deux droits et deux inscriptions.
// STUDENT_URL, CHROME_BIN, SESSION_COOKIES (fichier JSON hors dépôt), PHASE=avant|apres
const puppeteer = require('puppeteer-core');
const assert = require('node:assert/strict');
const fs = require('node:fs');

(async () => {
    const {STUDENT_URL, CHROME_BIN, SESSION_COOKIES, PHASE} = process.env;
    assert(['avant','apres'].includes(PHASE));
    const browser = await puppeteer.launch({executablePath: CHROME_BIN});
    if (process.env.RUNNER_TEMP) process.chdir(process.env.RUNNER_TEMP + '/doc-captures');
    try {
        await browser.setCookie(...JSON.parse(fs.readFileSync(SESSION_COOKIES, 'utf8')));
        for (const width of [390, 768, 1024, 1440]) {
            const page = await browser.newPage();
            const errors = [];
            page.on('response', r => {
                if (r.request().isNavigationRequest() || r.url().includes('integre=1')) console.log('HTTP', r.status(), new URL(r.url()).pathname);
            });
            page.on('pageerror', e => errors.push(e.message));
            page.on('response', r => {
                if (!/student-document-preparation\.(css|js)\?v=/.test(r.url())) return;
                if (!r.ok() || !/css|javascript/.test(r.headers()['content-type'])) errors.push(r.status());
            });
            await page.setViewport({width, height: width === 390 ? 844 : 900, deviceScaleFactor: width === 390 ? 2 : 1});
            const reporterNouveautes = async () => {
                const bouton = await page.evaluateHandle(() => [...document.querySelectorAll('button')]
                    .find(b => b.textContent.trim() === 'Plus tard' && b.getClientRects().length));
                if (bouton.asElement()) {
                    await bouton.asElement().click();
                    await page.waitForFunction(b => !b.isConnected || !b.getClientRects().length, {}, bouton);
                }
                await bouton.dispose();
            };
            const response = await page.goto(STUDENT_URL, {waitUntil:'networkidle2'});
            console.log('Fiche', PHASE, width, response.status(), new URL(page.url()).pathname);
            assert.equal(response.status(), 200, 'Échec du rendu de la fiche');
            assert.equal(new URL(page.url()).pathname, new URL(STUDENT_URL).pathname, 'Fiche redirigée');
            await reporterNouveautes();
            await page.screenshot({path:PHASE+'-fiche-'+width+'.png'});
            const root = '#preparationDocumentModal';
            if (PHASE === 'apres') {
                for (const type of ['certificat','attestation']) {
                    for (const intent of ['prepare','preview','download']) {
                        assert(await page.$('[data-preparation-document="'+type+'"][data-pdf-intent="'+intent+'"]'));
                    }
                }
                // Delay only the first fragment to inspect the real loading state.
                await page.setRequestInterception(true);
                let held;
                page.on('request', req => {
                    if (!held && req.url().includes('integre=1')) { held = req; return; }
                    req.continue();
                });
                await page.$eval('[data-preparation-document="attestation"][data-pdf-intent="preview"]', a => a.click());
                await page.waitForSelector(root+' .kd-skeleton', {visible:true});
                await page.waitForFunction(() => !document.querySelector('#preparationDocumentModal').getAnimations({subtree:true}).some(a => a.playState === 'running' && a.effect.getTiming().iterations === 1));
                assert(await page.$eval(root+' .kd-skeleton', el => {
                    const bounds = el.getBoundingClientRect(), dialog = el.closest('.modal-content').getBoundingClientRect();
                    return bounds.width >= Math.min(innerWidth-26, 400) && bounds.left >= dialog.left-1 && bounds.right <= dialog.right+1 && el.scrollWidth <= el.clientWidth;
                }), 'Le skeleton doit occuper la largeur de la fenêtre sans débordement');
                await page.screenshot({path:PHASE+'-chargement-'+width+'.png'});
                assert(held);
                await held.continue();
            } else {
                await page.$eval('[data-preparation-document="attestation"]', a => a.click());
            }
            await page.waitForSelector(root+' [data-preparation-content] .kd-panel', {visible:true});
            await page.waitForSelector(root+' [data-preparation-content] a, '+root+' [data-preparation-content] .kd-panel', {visible:true});
            await page.waitForFunction(() => !document.querySelector('#preparationDocumentModal').getAnimations({subtree:true}).some(a => a.playState === 'running' && a.effect.getTiming().iterations === 1));
            await page.screenshot({path:PHASE+'-attestation-'+width+'.png'});
            if (PHASE === 'apres') {
                assert(await page.evaluate(() => [...document.styleSheets].some(s => s.href?.includes('student-document-preparation.css?v='))));
                await page.waitForSelector('.kd-picker .au-select-trigger', {visible:true});
                if (width === 390) assert(await page.$eval(root+' .modal-content', el => {
                    const r = el.getBoundingClientRect();
                    return r.left >= 11 && r.right <= innerWidth-11 && r.top >= 11 && r.bottom <= innerHeight-11;
                }), 'La modale mobile conserve ses marges et reste dans le viewport');
                assert(await page.$eval(root+' [data-document-status]', el => el.dataset.documentStatus === 'blocked'));
                assert(await page.$eval(root+' button[data-pdf-action="preview"]', el => el.disabled));
                assert(await page.$eval(root+' button[data-pdf-action="download"]', el => el.disabled));
                const id = await page.$eval('.kd-card[aria-current="false"]', a => a.dataset.context);
                await page.$eval('[data-context="'+id+'"]', el => el.scrollIntoView({block:'center',behavior:'instant'}));
                await page.screenshot({path:PHASE+'-cartes-'+width+'.png'});
                await page.click('[data-context="'+id+'"]');
                await page.waitForSelector('[data-context="'+id+'"][aria-current="true"]');
                await page.waitForSelector('a[data-pdf-action="preview"]', {visible:true});
                assert(await page.$eval('[data-document-status]', el => el.dataset.documentStatus === 'ready'));
                const selectedId = id.replace('ligne-', '');
                assert.equal(await page.$eval('a[data-pdf-action="preview"]', a => new URL(a.href).searchParams.get('inscription_id')), selectedId);
                assert.equal(await page.$eval('a[data-pdf-action="download"]', a => new URL(a.href).searchParams.get('inscription_id')), selectedId);
                assert(await page.$eval('.kd-panel', el => el.scrollWidth <= el.clientWidth));
                await page.screenshot({path:PHASE+'-attestation-prete-'+width+'.png'});
                await page.$eval('[data-context="certificat"]', el => el.scrollIntoView({block:'center',behavior:'instant'}));
                await page.click('[data-context="certificat"]');
                await page.waitForSelector('article.kd-card');
                assert(await page.$eval('[data-document-status]', el => el.dataset.documentStatus === 'blocked'));
                await page.screenshot({path:PHASE+'-certificat-'+width+'.png'});
                await page.click('[data-context="attestation"]');
                await page.waitForSelector('[data-context="'+id+'"][aria-current="true"]');
                const url = await page.$eval('[data-preparation-lien]', a => a.href);
                await page.keyboard.press('Escape');
                await page.waitForSelector(root, {hidden:true});
                await page.goto(url, {waitUntil:'networkidle2'});
                await reporterNouveautes();
                await page.waitForSelector('[data-context="'+id+'"][aria-current="true"]');
                await page.waitForSelector('.kd-actions a', {visible:true});
                const accessibles = await page.$$eval('.kd-actions a', liens => liens.map(lien => {
                    const r = lien.getBoundingClientRect();
                    return lien.contains(document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2));
                }));
                await page.screenshot({path:PHASE+'-page-'+width+'.png', fullPage:true});
                assert.deepEqual(accessibles, [true,true], 'Les actions PDF doivent être accessibles au toucher');
                assert.deepEqual(errors, []);
            }
            await page.close();
        }
    } finally { await browser.close(); }
})().catch(e => {console.error(e); process.exitCode = 1;});
