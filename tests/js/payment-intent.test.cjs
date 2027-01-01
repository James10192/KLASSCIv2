'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const vm = require('node:vm');

const source = readFileSync(resolve(__dirname, '../../public/js/payment-intent.js'), 'utf8');
const receipt = {
    success: true, paiement_id: 42, numero_recu: 'REC-042', paiement_status: 'validé',
    recu_url: '/esbtp/paiements/42/recu', montant: 100000,
};

// Seul le serveur est partagé. Chaque poste charge un nouveau script sans stockage.
function poste() {
    const requests = [];
    const replies = [];
    let box;
    function element() {
        return {
            dataset: { paymentUrl: '/esbtp/inscriptions' }, style: {}, children: [],
            closest(selector) { return selector === '.modal' ? null : this; },
            querySelector() {}, setAttribute() {}, remove() {},
            append(...children) { this.children.push(...children); },
            showModal() { box = this; },
            close() { this.onclose?.(); },
        };
    }
    const form = element();
    const window = {};
    vm.runInNewContext(source, {
        window, document: { createElement: element, body: element() }, AbortSignal,
        fetch: async (url, opts) => {
            const body = typeof opts.body === 'string' ? JSON.parse(opts.body) : Object.fromEntries(opts.body || []);
            requests.push({ url, method: opts.method || 'GET', token: body.submission_token });
            const reply = replies.shift();
            if (!reply) throw new Error('Réponse perdue');
            return reply;
        },
    });
    const api = window.KlassciPaymentIntent;
    return {
        requests,
        respond(data, status = 200) {
            replies.push({ ok: status === 200, status, json: async () => data });
        },
        submit(id, montant = 100000) {
            return api.send(form, id, '/paiements', new URLSearchParams({ montant }));
        },
        mobile(id) {
            return api.send(form, id, '/paiements', { montant: 100000 }, { headers: {}, onError() {} });
        },
        check(id, readOnly = false) { return api.check(form, id, readOnly); },
        text() { return box.children.map(el => el.textContent).join(' '); },
        actions() { return box.children.at(-1).children; },
        confirm() { this.actions().at(-1).onclick(); },
    };
}

const created = { success: true, state: 'created', submission_token: 'A' };
const recorded = { ...created, ...receipt, state: 'recorded' };
const reserved = { ...created, state: 'reserved' };

for (const flow of ['submit', 'mobile']) {
    test(flow + ' · 4195 : après perte de réponse, autre poste vierge, lecture seule', async () => {
        const a = poste();
        a.respond(created);
        assert.equal(await a[flow](4195), null);
        assert.equal(a.requests[1].token, 'A');
        assert.match(a.text(), /interrompue/);
        const b = poste();
        b.respond(recorded);
        await b.check(4195, true);
        assert.match(b.text(), /REC-042/);
        assert.equal(b.actions().at(-1).href, receipt.recu_url);
        assert.deepEqual(b.requests.map(r => r.method), ['GET']);
        assert.equal(b.requests[0].url, '/esbtp/inscriptions/4195/versements');
        b.respond(recorded);
        assert.equal(await b[flow](4195), null);
        assert.equal(b.requests.filter(r => r.url === '/paiements').length, 0);
    });

    test(flow + ' · premier POST en vol, correction refusée, même clé et aucun rejeu automatique', async () => {
        const b = poste();
        b.respond(reserved);
        await b.check(1);
        b.confirm();
        assert.equal(b.requests.length, 1);
        b.respond(reserved);
        b.respond({ errors: { montant: ['Montant incorrect'] } }, 422);
        await b[flow](1);
        assert.equal(b.requests[2].token, 'A');
        b.respond(recorded);
        await b[flow](1);
        assert.match(b.text(), /REC-042/);
        assert.equal(b.requests.filter(r => r.url === '/paiements').length, 1);
    });
}

test('2700 : seconde remise explicite, confirmation du premier reçu et clé distincte', async () => {
    const b = poste();
    b.respond(recorded);
    await b.check(2700);
    assert.equal(b.actions().at(-1).textContent, 'Nouveau versement');
    b.confirm();
    assert.equal(b.requests.length, 1);
    b.respond({ ...created, submission_token: 'B' });
    b.respond({ ...receipt, paiement_id: 43 });
    assert.equal((await b.submit(2700, 80000)).paiement_id, 43);
    assert.deepEqual(b.requests.map(r => r.token), [undefined, 'A', 'B']);
});

test('deuxième poste devancé après confirmation : jamais de POST paiement', async () => {
    const b = poste();
    b.respond(recorded);
    await b.check(1);
    b.confirm();
    b.respond({ ...recorded, submission_token: 'B', numero_recu: 'REC-043' });
    assert.equal(await b.submit(1), null);
    assert.match(b.text(), /REC-043/);
    assert.equal(b.requests.length, 2);
});

test('réservation indisponible, double clic : aucun paiement', async () => {
    const b = poste();
    await Promise.all([b.submit(1), b.submit(1)]);
    assert.equal(b.requests.length, 1);
    assert.equal(b.requests[0].url, '/esbtp/inscriptions/1/versements');
});

test('réponse partielle avec paiement enregistré et nouveau dossier indépendant', async () => {
    const b = poste();
    b.respond(created);
    b.respond({ ...receipt, success: false }, 400);
    assert.equal((await b.submit(1)).paiement_id, 42);
    b.respond({ success: true, state: 'empty' });
    await b.check(2);
    b.respond({ ...created, submission_token: 'B' });
    b.respond({ errors: { montant: ['Montant refusé.'] } }, 422);
    assert.equal(await b.submit(2), null);
    assert.match(b.text(), /Montant refusé/);
    assert.equal(b.requests[3].token, null);
    assert.equal(b.requests[4].token, 'B');
});
