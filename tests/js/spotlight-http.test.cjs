const assert = require('node:assert/strict');
const { test } = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const blade = fs.readFileSync(path.resolve(__dirname, '../../resources/views/layouts/partials/spotlight.blade.php'), 'utf8');
const source = blade.slice(blade.indexOf('<script>') + 8, blade.lastIndexOf('</script>'));

function env() {
    const appels = [];
    const timers = new Map();
    let id = 0;
    const ctx = {
        window: {}, navigator: {}, AbortController,
        setTimeout: fn => { timers.set(++id, fn); return id; },
        clearTimeout: n => timers.delete(n),
        fetch: (url, options) => new Promise(resolve => appels.push({ url, options, resolve })),
    };
    vm.runInNewContext(source, ctx);
    const palette = ctx.window.klassciSpotlight();
    palette.$refs = {};
    palette.ouvert = true;
    palette._urlRecherche = '/search';
    palette._suggestions = [];
    const saisir = q => { palette.saisie = q; palette.surSaisie(false); };
    const tick = () => { const callbacks = [...timers.values()]; timers.clear(); callbacks.forEach(fn => fn()); };
    return { palette, appels, saisir, tick, timers };
}
const ok = title => ({ ok: true, json: async () => ({ results: [{ url: '/fiche', title }] }) });
const flush = () => new Promise(resolve => setImmediate(resolve));

test('temporise, ne lance qu’une lecture et ne rend que le dernier filtre', async () => {
    const e = env();
    e.saisir('ab'); e.saisir('abc'); e.tick();
    assert.equal(e.appels.length, 1);
    assert.equal(e.appels[0].url, '/search?q=abc');
    e.saisir('abcd'); e.tick(); e.saisir('abcde'); e.tick();
    assert.equal(e.appels.length, 1);
    assert.equal(e.appels[0].options.signal.aborted, false);
    e.appels[0].resolve(ok('ancien'));
    await flush();
    assert.equal(e.palette.elements.length, 0);
    assert.equal(e.appels.length, 2);
    assert.equal(e.appels[1].url, '/search?q=abcde');
    e.appels[1].resolve(ok('récent'));
    await flush();
    assert.equal(e.palette.elements[0].title, 'récent');
    assert.equal(e.palette.chargement, false);
    e.saisir('autre');
    assert.equal(e.palette.elements.length, 0);
});

for (const status of [429, 503]) {
    test('surcharge ' + status + ' : aucune relance implicite', async () => {
        const e = env();
        e.saisir('abc'); e.tick();
        e.saisir('abcd'); e.tick();
        e.saisir('abcde');
        e.appels[0].resolve({ ok: false, status });
        await flush();
        e.tick();
        assert.equal(e.appels.length, 1);
        assert.equal(e.palette.erreur, true);
        assert.equal(e.palette.chargement, false);
        e.saisir('abcdef'); e.tick();
        assert.equal(e.appels.length, 2);
    });
}

test('fermeture annule les demandes en attente, pas le SQL déjà lancé', async () => {
    const e = env();
    e.saisir('abc'); e.tick(); e.saisir('abcd'); e.tick();
    e.palette.fermer();
    assert.equal(e.appels[0].options.signal.aborted, false);
    e.appels[0].resolve(ok('ancien'));
    await flush();
    assert.equal(e.appels.length, 1);
    assert.equal(e.palette.elements.length, 0);
    assert.equal(e.palette.chargement, false);
});
