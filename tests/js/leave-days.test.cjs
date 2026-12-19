// 画面の日数の目安 (public/assets/js/lib/leave-days.js) を、PHP と同じ表 (tests/fixtures/leave-days.json) で確認する
//   node --test tests/js
const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const LeaveDays = require(path.join(__dirname, '../../public/assets/js/lib/leave-days.js'));
const fixture = require(path.join(__dirname, '../fixtures/leave-days.json'));

for (const c of fixture.cases) {
  test(`休暇日数: ${c.name}`, () => {
    const r = LeaveDays.count(c.start, c.end, c.unit, fixture.calendar);
    if (c.error) {
      assert.ok(r.error, `エラーになるはず: ${JSON.stringify(r)}`);
    } else {
      assert.equal(r.error, undefined, r.error);
      assert.equal(r.days, c.days);
    }
  });
}

test('存在しない日付はエラー', () => {
  assert.ok(LeaveDays.count('2026-02-30', '2026-03-02', 'full', fixture.calendar).error);
  assert.ok(LeaveDays.count('', '2026-03-02', 'full', fixture.calendar).error);
});

test('上限は PHP と同じ 31 日', () => {
  assert.equal(LeaveDays.MAX_SPAN_DAYS, 31);
});
