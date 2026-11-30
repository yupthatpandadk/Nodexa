const test = require('node:test');
const assert = require('node:assert/strict');
const {validateSnapshot, stage} = require('../../public/js/nodexa-update-progress.js');
const id = 'a'.repeat(32);
const time = '2026-11-30T00:00:00Z';
const sample = {attempt_id:id, percent:68,status:'running',updated_at:time};
test('matching attempt remains visible offline', () => {
    assert.deepEqual(validateSnapshot(sample,id,0,56), {percent:68,status:'running',timestamp:Date.parse(time)});
    assert.match(stage(68), /frontend/);
});
test('reject stale, unrelated or malformed snapshots', () => {
    for (const invalid of [{...sample,attempt_id:'b'.repeat(32)}, {...sample,percent:101}, {...sample,percent:'68'}, {...sample,updated_at:'invalid'}, {...sample,status:'unknown'}]) {
        assert.equal(validateSnapshot(invalid,id,0,0), null);
    }
    assert.equal(validateSnapshot(sample,id,Date.parse(time)+1,0),null);
    assert.equal(validateSnapshot(sample,id,0,79),null);
    assert.equal(validateSnapshot(sample,null,0,0),null);
});
test('terminal states remain explicit', () => {
    assert.equal(validateSnapshot({...sample,status:'completed'},id,0,0),null);
    assert.equal(validateSnapshot({...sample,percent:100},id,0,0),null);
    assert.equal(validateSnapshot({...sample,percent:100,status:'completed'},id,0,0).status,'completed');
    assert.equal(validateSnapshot({...sample,status:'failed'},id,0,0).status,'failed');
});
