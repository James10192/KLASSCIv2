const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

test('la modification rapide transmet le créneau affiché, indépendamment du début de journée', () => {
    const view = fs.readFileSync(path.resolve(__dirname,
        '../../resources/views/esbtp/enseignants/partials/availability-block.blade.php'), 'utf8');
    const start = view.indexOf('const changedSlots = []');
    const end = view.indexOf('fetch(', start);
    assert.ok(start >= 0 && end > start);
    for (const opening of [7, 8, 10]) {
        const slot = {dataset: {hour: '11', timeIndex: String(11 - opening), day: '5'},
            classList: {contains: s => s === 'available'}};
        const result = vm.runInNewContext(view.slice(start, end) + '\nJSON.stringify(changedSlots)', {
            id: 1, window: {modifiedSlots: {1: new Set(['slot'])}},
            document: {getElementById: () => slot},
        });
        assert.deepEqual(JSON.parse(result), [
            {day: 5, startTime: '11:00', endTime: '12:00', status: 'available'},
        ]);
    }
});
