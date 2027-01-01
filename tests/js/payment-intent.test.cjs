'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const { randomUUID } = require('node:crypto');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const vm = require('node:vm');

const source = readFileSync(resolve(__dirname, '../../public/js/payment-intent.js'), 'utf8');
const receipt = {
    success: true, paiement_id: 42, numero_recu: 'REC-042', paiement_status: 'en_attente',
    paiement: { url_show: '/esbtp/paiements/42' },
};

// Un onglet conserve son stockage entre deux chargements, mais perd son état JS.
function tab() {
    const storage = new Map();
    const requests = [];
    let box, api, reply;
    function element() {
        return {
            dataset: { paymentUser: '2', paymentUrl: '/esbtp/inscriptions' }, style: {},
            closest(selector) { return selector === '.modal' ? null : this; },
            querySelector() {}, setAttribute() {}, remove() {},
            append(...children) { this.children = children; },
            showModal() { box = this; },
            close() { this.onclose?.(); },
        };
    }
    const form = element();
    const sessionStorage = {
        getItem: key => storage.get(key),
        setItem: (key, value) => storage.set(key, value),
        removeItem: key => storage.delete(key),
    };
    function reload() {
        const window = {};
        vm.runInNewContext(source, {
            window, document: { createElement: element, body: element() },
            sessionStorage, crypto: { randomUUID }, AbortSignal,
            fetch: async (url, { body }) => {
                requests.push({ url, token: typeof body === 'string' ? JSON.parse(body).submission_token : body?.get('submission_token') });
                if (!reply) throw new Error('Réponse perdue');
                return reply;
            },
        });
        api = window.KlassciPaymentIntent;
    }
    reload();
    return {
        requests, reload, storage,
        respond(status, data) { reply = { ok: status === 200, status, json: async () => data }; },
        submit(id, montant = 100000) {
            return api.send(form, id, '/paiements', new URLSearchParams({ montant }));
        },
        mobile(id) {
            return api.send(form, id, '/paiements', {montant: 100000}, {headers: {}, onError() {}});
        },
        check(id) { return api.check(form, id); },
        text() { return box.children[1].textContent; },
        confirm() { box.children.at(-1).children.at(-1).onclick(); },
    };
}

test('4195 : réponse perdue, fermeture, lecture du reçu puis blocage du second POST', async () => {
    const page = tab();
    assert.equal(await page.submit(4195), null);
    const token = page.requests[0].token;
    assert.ok(token);
    page.reload();
    page.respond(200, receipt);
    await page.check(4195);
    assert.equal(page.requests[1].url, '/esbtp/inscriptions/4195/versements/' + token);
    assert.match(page.text(), /REC-042/);
    assert.match(page.text(), /attente/i);
    assert.equal(await page.submit(4195), null);
    assert.equal(page.requests.filter(r => r.token).length, 1);
    page.confirm();
    assert.equal(page.storage.size, 0);
});

test('404 après réouverture : la reprise réemploie la clé initiale, sans POST automatique', async () => {
    const page = tab();
    await page.submit(1);
    page.reload();
    page.respond(404, { success: false });
    await page.check(1);
    page.confirm();
    assert.equal(page.requests.length, 2);
    page.respond(200, receipt);
    assert.equal((await page.submit(1)).paiement.url_show, '/esbtp/paiements/42');
    assert.equal(page.requests[2].token, page.requests[0].token);
});

for (const flow of ['submit', 'mobile']) {
    test(flow + ' : réponse perdue puis contrôle 404 et correction refusée pendant le premier envoi', async () => {
        const page = tab();
        await page[flow](1);
        page.respond(404, {});
        await page.check(1);
        page.confirm();
        page.respond(422, {errors: {montant: ['Montant incorrect']}});
        await page[flow](1);
        assert.equal(page.requests[2].token, page.requests[0].token);
        assert.equal(page.storage.size, 1);
        page.respond(200, receipt);
        await page[flow](1);
        assert.match(page.text(), /REC-042/);
        assert.equal(page.requests.filter(r => r.token).length, 2);
    });
}

test('2700 : deux versements voulus ont des clés distinctes, même à montant identique', async () => {
    for (const second of [80000, 150000]) {
        const page = tab();
        page.respond(200, receipt);
        await page.submit(2700, 150000);
        page.respond(200, { ...receipt, paiement_id: 43 });
        await page.submit(2700, second);
        assert.equal(page.requests.length, 2);
        assert.notEqual(page.requests[0].token, page.requests[1].token);
    }
});

test('un paiement enregistré malgré une erreur de validation de l’inscription reste confirmé', async () => {
    const page = tab();
    page.respond(400, { ...receipt, success: false });
    assert.equal((await page.submit(1)).paiement_id, receipt.paiement_id);
    assert.equal(page.storage.size, 0);
    page.respond(422, { errors: { montant: ['Montant refusé.'] } });
    assert.equal(await page.submit(1), null);
    assert.match(page.text(), /Montant refusé/);
    assert.equal(page.storage.size, 0);
});

test('double clic simultané et stockage refusé : aucune deuxième mutation', async () => {
    const page = tab();
    page.respond(200, receipt);
    await Promise.all([page.submit(1), page.submit(1)]);
    assert.equal(page.requests.length, 1);
    page.storage.set = () => { throw new Error('Stockage indisponible'); };
    assert.equal(await page.submit(1), null);
    assert.equal(page.requests.length, 1);
});

test('un autre dossier réutilisant la fenêtre ne reprend pas la tentative interrompue', async () => {
    const page = tab();
    await page.submit(1);
    page.respond(200, receipt);
    await page.submit(2);
    assert.notEqual(page.requests[0].token, page.requests[1].token);
    assert.deepEqual([...page.storage.values()], [page.requests[0].token]);
});
