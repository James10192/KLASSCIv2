const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

test('Le professeur du lot est explicite et ne fuit pas entre deux sélections', async () => {
    const view = name => fs.readFileSync(path.join(__dirname,
        '../../resources/views/esbtp/lmd/planning/_bulk_' + name + '.blade.php'), 'utf8');
    assert.match(view('modal'), /name="lpb_user_id"\s+x-model="teacherChoice"/);
    const code = view('scripts');
    const registration = code.slice(code.indexOf("Alpine.data('lpbModal'"), code.lastIndexOf('        }));') + 12);
    const context = {annee_universitaire_id: 2, filiere_id: 8, niveau_id: 3, semestre: 1};
    const document = {querySelector: () => ({dataset: {lpeContext: JSON.stringify(context)}, classList: {contains: () => false}})};
    const sent = [];
    const submit = async payload => { sent.push(payload); return {success:true}; };
    let modal;
    const alpine = {data: (_, factory) => { modal = factory(); }};
    new Function('Alpine', 'document', 'submitBulk', 'window', 'clearAll', 'CustomEvent', registration)(
        alpine, document, submit, {dispatchEvent(){}}, () => {}, class {});
    modal.$el = {querySelector: () => null}; // le bouton Appliquer
    modal.onOpen({ecueIds: [11, 12]});
    modal.enabled.enseignant_principal_id = true;
    await modal.commit();
    assert.equal(sent.length, 0);
    modal.teacherChoice = '42';
    await modal.commit();
    assert.deepEqual(sent[0], {...context, ecue_ids:[11,12], fields:{enseignant_principal_id:42}});
    modal.onOpen({ecueIds:[13]});
    assert.equal(modal.teacherChoice, null);
    modal.enabled.volume_horaire_cm = true;
    modal.values.volume_horaire_cm = '15';
    await modal.commit();
    assert.deepEqual(sent[1].fields, {volume_horaire_cm:15});
    modal.enabled.enseignant_principal_id = true;
    modal.teacherChoice = '';
    await modal.commit();
    assert.deepEqual(sent[2].fields, {volume_horaire_cm:15, enseignant_principal_id:null});
});
