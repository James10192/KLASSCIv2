const fs = require('node:fs');
const assert = require('node:assert/strict');
const puppeteer = require('puppeteer-core');
const {RUNNER_TEMP: dir, CHROME_BIN, SESSION_COOKIES, PHASE} = process.env;

// Seule la réponse du POST est perdue. Le contrôleur travaille sur le dossier fictif du runner.
(async () => {
    assert.equal(process.env.GITHUB_ACTIONS, 'true');
    const {path, id, category} = JSON.parse(fs.readFileSync(dir + '/versement.json', 'utf8'));
    const url = new URL(path, 'http://127.0.0.1:8000');
    assert.equal(url.origin, 'http://127.0.0.1:8000');
    const browser = await puppeteer.launch({executablePath: CHROME_BIN});
    const report = {phase: PHASE, erreurs: [], envois: 0};
    const dest = `${dir}/doc-captures/versement-${PHASE}`;
    try {
        await browser.setCookie(...JSON.parse(fs.readFileSync(SESSION_COOKIES, 'utf8')));
        const page = await browser.newPage();
        await page.setViewport({width: 1440, height: 900, deviceScaleFactor: 1});
        page.on('pageerror', err => report.erreurs.push(err.message.slice(0, 120)));
        page.on('request', r => { if (r.method() === 'POST' && r.url().endsWith('/valider-avec-paiement')) report.envois++; });
        const res = await page.goto(url.href, {waitUntil: 'networkidle2'});
        assert.equal(res.status(), 200);
        assert.equal(new URL(page.url()).pathname, url.pathname);
        for (const label of ['Plus tard', 'Rappeler plus tard']) {
            const button = await page.evaluateHandle(label => [...document.querySelectorAll('button')]
                .find(b => b.textContent.trim() === label && b.offsetWidth), label);
            if (button.asElement()) {
                await button.asElement().click();
                await page.waitForFunction(b => !b.isConnected || !b.offsetWidth, {}, button);
            }
        }
        await page.evaluate(id => window.ouvrirModalCreerPaiement(id), id);
        await page.waitForSelector('#modalCreerPaiement.show', {visible: true});
        await page.select('#creer_categorie', String(category));
        await page.waitForFunction(() => document.getElementById('creer_montant').value === '150000');
        await page.waitForFunction(() => document.getElementById('creer_mode').closest('.au-select')._x_dataStack?.length);
        await page.evaluate(() => {
            const mode = document.getElementById('creer_mode');
            mode.value = 'especes';
            if (!mode.value) throw Error('Espèces indisponibles');
            mode.dispatchEvent(new Event('change', {bubbles: true}));
            document.getElementById('creer_montant').value = '100000';
            document.getElementById('creer_date').value = new Date().toISOString().slice(0, 10);
            const initial = window.fetch;
            window.fetch = async (url, init) => {
                if (init?.method === 'POST' && String(url).endsWith('/valider-avec-paiement')) {
                    // Le témoin ne doit pas consommer le solde du second passage.
                    if (window.KlassciPaymentIntent) {
                        const response = await initial(url, init);
                        const data = await response.json();
                        window.recuTest = {formulaire: [...init.body.keys()].filter(f => f !== '_token'), status: response.status, id: data.paiement_id, erreur: data.success ? null : data.message, champs: Object.keys(data.errors || {})};
                    }
                    throw new TypeError('Réponse interrompue pour la recette');
                }
                return initial(url, init);
            };
            document.querySelector('#formCreerPaiement').requestSubmit();
        });
        const apres = PHASE === 'apres';
        const selector = apres ? 'dialog[data-payment-intent][open]' : 'body > [role="alert"]';
        await page.waitForSelector(selector, {visible: true, timeout: 12000});
        await page.waitForFunction(s => Number(getComputedStyle(document.querySelector(s)).opacity) === 1, {}, selector);
        await page.evaluate(() => document.fonts.ready);
        const bounds = await page.$eval(selector, el => ({text: el.innerText, overflow: el.scrollWidth - el.clientWidth}));
        assert.ok(bounds.overflow <= 1);
        assert.match(bounds.text, apres ? /Vérifier le versement/ : /Erreur lors de la soumission/);
        await page.screenshot({path: dest + '.png'});
        if (apres) {
            const recu = await page.evaluate(() => window.recuTest);
            assert.equal(recu.status, 200, JSON.stringify(recu));
            assert.ok(recu.id);
            await page.click('dialog[data-payment-intent] .btn-primary');
            await page.waitForFunction(() => document.querySelector('dialog[open]')?.innerText.includes('déjà enregistré'));
            assert.equal(report.envois, 1);
            report.recuRetrouve = true;
            await page.screenshot({path: dest + '-recu.png'});
        }
        assert.deepEqual(report.erreurs, []);
    } finally {
        fs.writeFileSync(dest + '.json', JSON.stringify(report, null, 2));
        await browser.close();
    }
})().catch(err => { console.error(err); process.exitCode = 1; });
