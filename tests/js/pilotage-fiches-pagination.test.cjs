const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function dashboard() {
    const source = fs.readFileSync('resources/views/esbtp/pilotage-academique/_dashboard-script.blade.php','utf8');
    let create;
    vm.runInNewContext(source.split('<script>')[1].split('</script>')[0], {
        document: {addEventListener: (_, run) => run()},
        Alpine: {data: (_, factory) => { create = factory; }},
        URLSearchParams,
    });
    const app = create({dataUrl:'/data'});
    app.formFilters = () => ({class_id:108,period:1,year_id:1,system:'LMD'});
    app.$nextTick = () => {};
    app.data.sheets_pagination = {current_page:1,has_more:true};
    return app;
}

test('pagination isolée et bornée avec conservation des filtres', async () => {
    const a = dashboard();
    const calls = [];
    a.fetchJson = async url => {
        calls.push(url);
        return {sheets:[11], sheets_pagination:{current_page:2,has_more:false}};
    };
    await a.changeSheetPage(-1);
    await a.changeSheetPage(1);
    await a.changeSheetPage(1);
    assert.equal(calls.length,1);
    const params = new URLSearchParams(calls[0].split('?')[1]);
    assert.deepEqual(Object.fromEntries(params),{class_id:'108',period:'1',year_id:'1',system:'LMD',sheets_only:'1',sheets_page:'2'});
    assert.equal(a.data.sheets[0],11);
});

test('une réponse tardive ne remplace pas la nouvelle classe', async () => {
    const a = dashboard();
    let resolve;
    a.fetchJson = () => new Promise(done => {resolve = done;});
    const old = a.changeSheetPage(1);
    a.fetchJson = async () => ({sheets:[99]});
    await a.load();
    resolve({sheets:[11]});
    await old;
    assert.equal(a.data.sheets[0],99);
});
