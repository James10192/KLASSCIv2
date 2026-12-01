'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const blade = fs.readFileSync(path.resolve(__dirname, '../../resources/views/esbtp/paiements/create.blade.php'), 'utf8');
assert.ok(blade.includes("@include('esbtp.paiements.partials._caisse-inscription-picker')"));
const source = fs.readFileSync(path.resolve(__dirname, '../../resources/views/esbtp/paiements/partials/_caisse-inscription-picker.blade.php'), 'utf8')
    .replace("@json(route('esbtp.api.caisse.inscriptions'))", "'/caisse'");
function env() {
    const appels = [], erreurs = [];
    const ctx = {window: {}, URLSearchParams, AbortController, setTimeout, clearTimeout,
        fetch: (url, options) => new Promise(resolve => appels.push({url, options, resolve})),
        debugWarn: (...args) => erreurs.push(args)};
    vm.runInNewContext(source, ctx);
    return {picker: ctx.window.caisseInscriptionPicker(), appels, erreurs};
}
const ok = id => ({ok: true, json: async () => ({results: [{id}]})});
const tour = () => new Promise(resolve => setImmediate(resolve));
test('seul le dernier filtre est lancé après la lecture active', async () => {
    const {picker:p, appels:a} = env();
    const work = p.charger();
    p.q = 'Ko'; p.charger();
    p.q = 'Kouadio Marcel'; p.charger();
    p.rechercheAnciens = true; p.charger();
    assert.equal(a.length, 1);
    a[0].resolve(ok(1)); await tour();
    assert.equal(a.length, 2);
    assert.match(a[1].url, /q=Kouadio\+Marcel&anciennes=1/);
    assert.equal(p.rows.length, 0);
    a[1].resolve(ok(2)); await work;
    assert.equal(p.rows[0].id, 2);
    assert.equal(p.chargement, false);
});
test('les demandes identiques en cours ne doublent pas les lectures', async () => {
    const {picker:p, appels:a} = env();
    p.q = 'A'; const work = p.charger(); p.charger();
    a[0].resolve(ok(3)); await work;
    assert.equal(a.length, 1);
    assert.equal(p.rows[0].id, 3);
});
test('un 429 annule la demande en attente, permet de réessayer sans reload', async () => {
    const {picker:p, appels:a} = env();
    const work = p.charger(); p.q = 'B'; p.charger();
    a[0].resolve({ok:false,status:429}); await work;
    assert.equal(a.length, 1);
    assert.match(p.erreur, /surchargé/);
    assert.equal(p.rows.length, 0);
    const next = p.charger(); a[1].resolve(ok(4)); await next;
    assert.equal(p.rows[0].id, 4);
    assert.equal(p.erreur, '');
});
test('une saisie pendant la réponse ne rend pas les résultats obsolètes', async () => {
    const {picker:p, appels:a} = env();
    const work = p.charger();
    p.planifier('nouveau');
    a[0].resolve(ok(5)); await work;
    assert.equal(p.rows.length, 0);
    assert.equal(p.chargement, true);
    const next = p.charger();
    a[1].resolve(ok(6)); await next;
    assert.equal(p.rows[0].id, 6);
});
test('la destruction annule la lecture navigateur et empêche une reprise', async () => {
    const {picker:p, appels:a} = env();
    const work = p.charger(); p.q = 'C'; p.charger(); p.destroy();
    assert.equal(a[0].options.signal.aborted, true);
    a[0].resolve(ok(7)); await work;
    assert.equal(a.length, 1); assert.equal(p.rows.length, 0);
});

const mobileBlade = fs.readFileSync(path.resolve(__dirname, '../../resources/views/esbtp/paiements/partials/_encaisser-mobile.blade.php'), 'utf8');
const mobileSource = mobileBlade.slice(mobileBlade.indexOf('<script>') + 8, mobileBlade.lastIndexOf('</script>'));
function mobileEnv() {
    const appels = [], timers = new Map();
    let id = 0;
    const ctx = {window: {}, URLSearchParams, AbortController,
        setTimeout: fn => { timers.set(++id, fn); return id; },
        clearTimeout: n => timers.delete(n),
        fetch: (url, options) => new Promise(resolve => appels.push({url, options, resolve}))};
    vm.runInNewContext(mobileSource, ctx);
    const p = ctx.window.mabEncaisser();
    p.cfg.urls.inscriptions = '/caisse';
    const tick = () => { const fns = [...timers.values()]; timers.clear(); fns.forEach(fn => fn()); };
    return {p, appels, tick};
}
test('mobile : saisie temporisée, dernière portée seule, aucune annulation SQL présumée', async () => {
    const {p, appels:a, tick} = mobileEnv();
    p.planifierRecherche('a'); p.planifierRecherche('ab'); tick();
    assert.equal(a.length, 1); assert.match(a[0].url, /q=ab$/);
    p.planifierRecherche('abc'); tick();
    p.rechercheAnciens = true; p.chercher();
    assert.equal(a.length, 1); assert.equal(a[0].options.signal.aborted, false);
    a[0].resolve(ok(1)); await tour();
    assert.equal(a.length, 2);
    assert.match(a[1].url, /q=abc&anciennes=1/);
    assert.equal(p.inscriptions.length, 0);
    a[1].resolve(ok(2)); await tour();
    assert.equal(p.inscriptions[0].id, 2); assert.equal(p.chargement.liste, false);
    let choisi = null; p.choisirInscription = row => { choisi = row.id; };
    p.choisirLigne({id:1}); assert.equal(choisi, null);
    p.choisirLigne({id:2}); assert.equal(choisi, 2);
    p.planifierRecherche('autre'); p.choisirLigne({id:2}); assert.equal(p.inscriptions.length, 0);
});
for (const status of [429, 503]) {
    test('mobile : surcharge '+status+' sans relance automatique, reprise explicite', async () => {
        const {p, appels:a, tick} = mobileEnv();
        p.erreurGlobale = 'Erreur de résolution à conserver';
        const work = p.chercher(); p.planifierRecherche('a'); tick(); p.planifierRecherche('ab');
        a[0].resolve({ok:false,status}); await work; tick();
        assert.equal(a.length, 1); assert.match(p.erreurListe, /surchargé/);
        assert.equal(p.erreurGlobale, 'Erreur de résolution à conserver');
        assert.equal(p.chargement.liste, false);
        const next = p.chercher(); a[1].resolve(ok(3)); await next;
        assert.equal(p.erreurListe, ''); assert.equal(p.inscriptions[0].id, 3);
    });
}
test('mobile : destruction empêche une lecture suivante et un résultat tardif', async () => {
    const {p, appels:a, tick} = mobileEnv();
    const work = p.chercher(); p.planifierRecherche('a'); tick(); p.destroy();
    assert.equal(a[0].options.signal.aborted, true);
    a[0].resolve(ok(4)); await work;
    assert.equal(a.length, 1); assert.equal(p.inscriptions.length, 0);
});
