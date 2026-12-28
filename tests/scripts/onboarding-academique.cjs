// Rendu Blade réel, sans données d'école. Le transport de l'aperçu est simulé.
// CHROME_PATH=/chemin/vers/chrome node --test tests/scripts/onboarding-academique.cjs
const { test } = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const source = file => fs.readFileSync(path.join(root, file), 'utf8');

test('Navigation clavier du formulaire LMD puis correction du récapitulatif', {
    skip: !process.env.CHROME_PATH, timeout: 30000,
}, async () => {
    const puppeteer = require('puppeteer-core');
    const html = execFileSync('php', ['-r', String.raw`
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo view("onboarding.academique", ["mode" => "lmd"])->render();
    `], {
        cwd: root, encoding: 'utf8',
        env: {...process.env, APP_ENV: 'testing', DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:',
            CACHE_DRIVER: 'array', CACHE_STORE: 'array', SESSION_DRIVER: 'array'},
    });
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME_PATH, headless: true });
    try {
        for (const width of [360, 1280]) {
            const page = await browser.newPage();
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.setViewport({ width, height: 900 });
            await page.setContent('<!doctype html><html lang="fr"><style>*{box-sizing:border-box}' +
                source('public/css/school-onboarding.css') + '</style><body class="ob"><main class="ob-wrap"><section class="ob-sheet">' +
                html + '</section></main></body></html>');
            // Sans JS, la saisie complète et les boutons natifs restent disponibles.
            assert.equal(await page.$$eval('fieldset:not([hidden])', items => items.length), 5);
            await page.evaluate(() => {
                window.attempts = 0;
                window.fetch = async (url, {body}) => {
                    window.submission = Object.fromEntries(body);
                    if (!window.attempts++) {
                        return new Response(JSON.stringify({errors: {fin: ['Date de fin invalide']}}), {status: 422});
                    }
                    return new Response('<h2 tabindex="-1">Confirmation</h2><a data-correct href="#">Corriger</a>');
                };
            });
            await page.addScriptTag({content: source('public/js/onboarding-academique.js')});
            const fill = async values => page.evaluate(entries => {
                for (const [name, value] of Object.entries(entries)) document.querySelector('[name="' + name + '"]').value = value;
            }, values);
            const next = async () => {
                await page.focus('[data-next]');
                await page.keyboard.press('Enter');
            };
            await next();
            assert.equal(await page.evaluate(() => document.activeElement.name), 'annee');
            await fill({annee:'2026-2027', debut:'2026-09-01', fin:'2026-07-01'});
            await next();
            await fill({domaine:'Sciences', code_domaine:'ST'});
            await next();
            await fill({mention:'Informatique', code_mention:'INFO'});
            await next();
            await page.select('[name=niveau]', 'LMD-L1');
            await page.focus('[name=specialisation]');
            await page.keyboard.press('Space');
            assert.ok(await page.$eval('[name=parcours]', input => !input.disabled && input.required));
            await page.keyboard.press('Space');
            await next();
            await fill({classe:'Info L1', code_classe:'IF1', places:25});
            await page.click('[data-preview]');
            await page.waitForFunction(() => document.activeElement.name === 'fin');
            assert.equal(await page.$eval('#ob-erreur', el => el.textContent), 'Date de fin invalide');
            await fill({fin:'2027-07-01'});
            for (let i = 0; i < 4; i++) await next();
            await page.click('[data-preview]');
            await page.waitForFunction(() => document.activeElement.tagName === 'H2');
            const data = await page.evaluate(() => window.submission);
            assert.equal(data.mention, 'Informatique');
            assert.equal(data.places, '25');
            assert.equal(data.fin, '2027-07-01');
            assert.equal(data.parcours, undefined);
            await page.click('[data-correct]');
            assert.equal(await page.evaluate(() => document.activeElement.name), 'annee');
            assert.equal(await page.$eval('[name=classe]', el => el.value), 'Info L1');
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            assert.deepEqual(errors, []);
            await page.close();
        }
    } finally {
        await browser.close();
    }
});
