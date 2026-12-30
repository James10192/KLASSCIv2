const assert = require('node:assert/strict');
const {setImmediate: terminer} = require('node:timers/promises');

// Un seul dialogue pour plusieurs générations du registre AJAX.
const annee = Object.assign(new EventTarget(), {value: '25'});
const recherche = new EventTarget(), pdf = new EventTarget(), excel = new EventTarget();
const liste = Object.assign(new EventTarget(), {querySelectorAll: () => []});
Object.defineProperty(liste, 'textContent', {set(texte) { this.innerHTML = texte; }});
const champs = {
    form: Object.assign(new EventTarget(), {elements: {annee_universitaire_id: annee}}),
    '[data-prj-liste]': liste,
    '[data-prj-etat]': {classList: {toggle() {}}},
    '#prj-recherche': recherche,
    '[data-prj-tout]': new EventTarget(),
    '[data-prj-fermer]': new EventTarget(),
};
const dialogue = Object.assign(new EventTarget(), {
    dataset: {url: '/perimetres'}, showModal() {},
    querySelector: s => champs[s], querySelectorAll: () => [pdf, excel],
});
global.window = new EventTarget();
global.history = {pushState() {}};
global.document = Object.assign(new EventTarget(), {body: {append() {}}, getElementById: () => dialogue});
const demandes = [];
global.fetch = url => new Promise(resolve => demandes.push({
    url, repondre: html => resolve({ok: true, text: async () => html}),
}));
require('../../public/js/preparation-jury.js');
function ouvrir(prjOuvrir) {
    document.closest = () => ({dataset: {prjOuvrir}});
    document.dispatchEvent(new Event('click'));
}

(async () => {
    let libelle;
    annee.addEventListener('change', () => { libelle = annee.value; });
    ouvrir('25');
    recherche.value = 'promotion A';
    pdf.disabled = excel.disabled = false;
    ouvrir('26');
    assert.equal(libelle, '26');
    assert.equal(recherche.value, '');
    assert.ok(pdf.disabled && excel.disabled);
    assert.equal(demandes.length, 2);
    assert.equal(demandes[1].url, '/perimetres?annee_universitaire_id=26');
    demandes[1].repondre('Aucun bulletin');
    await terminer();
    demandes[0].repondre('Promotion A');
    await terminer();
    assert.equal(liste.innerHTML, 'Aucun bulletin');
    ouvrir('26');
    assert.equal(demandes.length, 2);
    dialogue.dataset.classe = '42';
    dialogue.dataset.semestre = '1';
    ouvrir('');
    assert.equal(demandes[2].url, '/perimetres?annee_universitaire_id=26&classe_id=42&semestre=1');
    console.log('Préparation jury, année AJAX et réponse tardive OK');
})();
