const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const test = require('node:test');

test('Seul le dernier changement d’année alimente le résumé des frais', async () => {
    const blade = fs.readFileSync('resources/views/esbtp/inscriptions/create.blade.php', 'utf8');
    const extrait = blade.slice(blade.indexOf('let fraisRequest;'), blade.indexOf('// Blocage submit pendant chargement frais'));
    const champs = {
        classe_id: { value: '8' },
        annee_universitaire_id: { value: '1' },
        affectation_status: { value: 'non_affecté' },
        statut_etablissement: { value: 'ancien' },
        fraisContainer: {},
    };
    const affiche = [];
    const appels = [];
    let changement;
    vm.runInNewContext(extrait, {
        document: {
            getElementById: id => champs[id],
            addEventListener: (_, fn) => { changement = fn; },
        },
        URLSearchParams, AbortController, isLoadingFrais: false,
        fetch: (url, { signal }) => new Promise(resolve => appels.push({ url, signal, resolve })),
        updateResumeFrais() {},
        updateFraisContainer: frais => affiche.push(frais),
    });
    const event = { target: { id: 'annee_universitaire_id' } };
    changement(event);
    champs.annee_universitaire_id.value = '2';
    changement(event);
    assert.equal(appels.length, 2);
    assert.equal(appels[0].signal.aborted, true);
    const params = new URL(appels[1].url, 'https://example.test').searchParams;
    for (const id of ['annee_universitaire_id', 'statut_etablissement', 'affectation_status']) {
        assert.equal(params.get(id), champs[id].value);
    }
    for (const i of [1, 0]) {
        appels[i].resolve({ ok: true, json: () => ({ success: true, frais: i }) });
        await new Promise(resolve => setImmediate(resolve));
    }
    assert.deepEqual(affiche, [1]);
});
