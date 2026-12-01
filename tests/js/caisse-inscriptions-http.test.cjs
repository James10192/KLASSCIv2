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
