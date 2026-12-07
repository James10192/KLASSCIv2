'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.resolve(__dirname, '../../public/js/auth-csrf-refresh.js'), 'utf8');
const interval = 30 * 60 * 1000;
const tour = () => new Promise(resolve => setImmediate(resolve));

function environnement() {
    let now = 0, timer, timeout, submits = 0;
    const appels = [], listeners = {}, erreurs = [];
    const input = {value: 'ancien'};
    const meta = {setAttribute: (_, val) => { meta.content = val; }};
    const document = {
        currentScript: {dataset: {url: '/csrf-token-refresh'}},
        visibilityState: 'hidden',
        addEventListener: (name, fn) => { listeners[name] = fn; },
        querySelectorAll: () => [input], querySelector: () => meta,
    };
    const form = {
        isConnected: true, querySelector: () => input,
        requestSubmit: () => { const event = submit(); if (!event.prevented) submits++; },
    };
    function submit() {
        const event = {target: form, prevented: false, preventDefault() { this.prevented = true; }};
        listeners.submit(event);
        return event;
    }
    vm.runInNewContext(source, {
        Date: {now: () => now}, document, window: {addEventListener: (name, fn) => {listeners[name] = fn;}},
        setInterval: (fn, delay) => {assert.equal(delay, interval); timer = fn;},
        AbortController,
        setTimeout: (fn, delay) => { assert.equal(delay, 5000); timeout = fn; return 1; },
        clearTimeout: () => { timeout = null; },
        fetch: (url, options) => new Promise((resolve, reject) => {
            options.signal.addEventListener('abort', () => reject(new Error('Timeout')));
            appels.push({url, options, resolve});
        }),
        console: {warn: (...args) => erreurs.push(args)},
    });
    return {appels, document, input, meta, erreurs, submit, submits: () => submits,
        tick: (temps) => {now = temps; timer();},
        visible: () => {document.visibilityState = 'visible'; listeners.visibilitychange();},
        pageshow: () => listeners.pageshow(),
        timeout: () => timeout(),
    };
}

test('onglet masqué : aucun GET, retour visible : un GET partagé et token mis à jour', async () => {
    const e = environnement();
    e.tick(interval); e.tick(2 * interval); e.tick(3 * interval);
    assert.equal(e.appels.length, 0);
    e.visible(); e.pageshow(); e.tick(3 * interval);
    assert.equal(e.appels.length, 1);
    assert.equal(e.appels[0].options.credentials, 'same-origin');
    assert.equal(e.appels[0].options.cache, 'no-store');
    e.appels[0].resolve({ok: true, json: async () => ({token: 'nouveau'})});
    await tour();
    assert.equal(e.input.value, 'nouveau');
    assert.equal(e.meta.content, 'nouveau');
});

test('soumission pendant le GET : un seul POST natif après actualisation', async () => {
    const e = environnement();
    e.tick(interval); e.visible();
    assert.equal(e.submit().prevented, true);
    assert.equal(e.submit().prevented, true);
    assert.equal(e.appels.length, 1);
    assert.equal(e.submits(), 0);
    e.appels[0].resolve({ok: true, json: async () => ({token: 'nouveau'})});
    await tour();
    assert.equal(e.submits(), 1);
    assert.equal(e.input.value, 'nouveau');
});

test('429 : aucune rafale, jeton précédent conservé, soumission native autorisée', async () => {
    const e = environnement();
    e.tick(interval); e.visible();
    e.appels[0].resolve({ok: false, status: 429});
    await tour();
    e.pageshow(); e.tick(interval + 1);
    assert.equal(e.appels.length, 1);
    assert.equal(e.erreurs.length, 1);
    assert.equal(e.input.value, 'ancien');
    assert.equal(e.submit().prevented, false);
});

test('réseau bloqué : la soumission ne reste pas suspendue au GET', async () => {
    const e = environnement();
    e.tick(interval); e.visible();
    assert.equal(e.submit().prevented, true);
    e.timeout();
    await tour();
    assert.equal(e.appels.length, 1);
    assert.equal(e.submits(), 1);
    assert.equal(e.input.value, 'ancien');
    assert.equal(e.erreurs.length, 1);
});
