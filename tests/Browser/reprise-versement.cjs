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
    const avant = PHASE === 'avant';
    const browser = await puppeteer.launch({executablePath: CHROME_BIN});
    const report = {phase: PHASE, erreurs: [], envois: 0};
    const dest = `${dir}/doc-captures/versement-${PHASE}`;
    try {
        await browser.setCookie(...JSON.parse(fs.readFileSync(SESSION_COOKIES, 'utf8')));
        const first = await browser.newPage();
        async function ouvrir(page) {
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
        }
        await ouvrir(first);
        await first.select('#creer_categorie', String(category));
        await first.waitForFunction(() => document.getElementById('creer_montant').value === '150000');
        await first.waitForFunction(() => document.getElementById('creer_mode').closest('.au-select')._x_dataStack?.length);
        await first.evaluate(avant => {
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
                    if (!avant) {
                        const response = await initial(url, init);
                        const data = await response.json();
                        window.recuTest = {status: response.status, id: data.paiement_id, erreur: data.success ? null : data.message, champs: Object.keys(data.errors || {})};
                    }
                    throw new TypeError('Réponse interrompue pour la recette');
                }
                return initial(url, init);
            };
            document.querySelector('#formCreerPaiement').requestSubmit();
        }, avant);
        const selector = 'dialog[data-payment-intent][open]';
        await first.waitForSelector(selector, {visible: true, timeout: 12000});
        assert.match(await first.$eval(selector, el => el.innerText), /Vérifier le versement/);
        const recu = await first.evaluate(() => window.recuTest);
        if (!avant) {
            assert.equal(recu.status, 200, JSON.stringify(recu));
            assert.ok(recu.id);
        }
        // A fermé. B utilise la même identité mais un contexte de stockage vierge.
        await first.close();
        const poste = await browser.createBrowserContext();
        await poste.setCookie(...JSON.parse(fs.readFileSync(SESSION_COOKIES, 'utf8')));
        const autre = await poste.newPage();
        await ouvrir(autre);
        if (!avant) {
            await autre.waitForSelector(selector, { visible: true });
            const texte = await autre.$eval(selector, el => el.innerText);
            assert.match(texte, /déjà enregistré/);
            assert.match(texte.replace(/\s/g, ''), /100000/);
            report.recuRetrouve = true;
        } else {
            assert.equal(await autre.$(selector), null);
        }
        // Avant, le témoin coupe avant le serveur pour préserver les frais du test.
        assert.equal(report.envois, avant ? 0 : 1);
        await autre.evaluate(() => document.fonts.ready);
        const cadre = await autre.$eval(avant ? '#modalCreerPaiement' : selector, el => el.scrollWidth - el.clientWidth);
        assert.ok(cadre <= 1);
        await autre.screenshot({path: dest + '.png'});
        assert.deepEqual(report.erreurs, []);
    } finally {
        fs.writeFileSync(dest + '.json', JSON.stringify(report, null, 2));
        await browser.close();
    }
})().catch(err => { console.error(err); process.exitCode = 1; });
