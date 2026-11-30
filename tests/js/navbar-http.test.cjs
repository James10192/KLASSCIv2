'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const blade = fs.readFileSync(path.resolve(__dirname, '../../resources/views/layouts/app.blade.php'), 'utf8');
const debut = blade.indexOf('        let navbarChargement = false;');
const fin = blade.indexOf('        // Update notifications', debut);
assert.ok(debut >= 0 && fin > debut);
const source = blade.slice(debut, fin).replace('{{ route("navbar.summary") }}', '/navbar/summary');

function environnement() {
    const appels = [], rendus = [], erreurs = [];
    const contexte = {
        fetch: (url, options) => new Promise(resolve => appels.push({url, options, resolve})),
        updateNotifications: (items) => rendus.push(items[0]),
        updateMessages: () => {}, updateQuickActions: () => {},
        debugError: (...args) => erreurs.push(args),
        document: {getElementById: () => null},
    };
    vm.runInNewContext(source, contexte);
    return {appels, rendus, erreurs, charger: contexte.loadNavbarData};
}
function reponse(id) {
    return {ok: true, json: async () => ({
        notifications: {notifications: [id], unread_count: 1},
        messages: {messages: [], unread_count: 0}, quick_actions: {actions: []}
    })};
}
const tour = () => new Promise(resolve => setImmediate(resolve));

test('une lecture en cours et une seule actualisation suivante pour plusieurs mutations', async () => {
    const e = environnement();
    const travail = e.charger();
    e.charger(); e.charger(); e.charger();
    assert.equal(e.appels.length, 1);
    assert.equal(e.appels[0].url, '/navbar/summary');
    assert.equal(e.appels[0].options.credentials, 'same-origin');
    e.appels[0].resolve(reponse('ancien'));
    await tour();
    assert.equal(e.appels.length, 2);
    assert.deepEqual(e.rendus, []);
    e.appels[1].resolve(reponse('frais'));
    await travail;
    assert.deepEqual(e.rendus, ['frais']);
    assert.equal(e.appels.length, 2);
});

test('HTTP 429 ne provoque aucune relance spontanée, action suivante possible', async () => {
    const e = environnement();
    let travail = e.charger();
    e.appels[0].resolve({ok: false, status: 429});
    await travail;
    assert.equal(e.appels.length, 1);
    assert.equal(e.erreurs.length, 1);
    travail = e.charger();
    e.appels[1].resolve(reponse('reprise'));
    await travail;
    assert.deepEqual(e.rendus, ['reprise']);
});

test('une réponse incomplète ne produit aucun rendu partiel', async () => {
    const e = environnement();
    const travail = e.charger();
    e.appels[0].resolve({ok: true, json: async () => ({notifications: {notifications: ['partiel']}})});
    await travail;
    assert.deepEqual(e.rendus, []);
    assert.equal(e.erreurs.length, 1);
});
