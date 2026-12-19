const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const CalendarGrid = require(path.join(__dirname, '../../public/assets/js/lib/calendar-grid.js'));
const TimeFormat = require(path.join(__dirname, '../../public/assets/js/lib/time-format.js'));

const data = {
  weekly_holidays: [0, 6],
  holidays: { '2026-12-29': '年末年始休暇' },
  today: '2026-12-18',
  events: [
    { id: 1, start: '2026-12-25', end: '2026-12-29' },
    { id: 2, start: '2026-11-30', end: '2026-12-01' },
  ],
};

test('日曜始まりで、月の前後の日も含めて週単位に並べる', () => {
  const g = CalendarGrid.build('2026-12', data);
  assert.equal(g.title, '2026年12月');
  assert.equal(g.weeks.length, 5);
  assert.ok(g.weeks.every((w) => w.length === 7));
  assert.equal(g.weeks[0][0].date, '2026-11-29'); // 12/1 は火曜
  assert.equal(g.weeks[0][0].inMonth, false);
  assert.equal(g.weeks[4][6].date, '2027-01-02');
});

test('休日・祝日には休暇を載せない (休暇日数に数えないため)', () => {
  const cells = Object.fromEntries(CalendarGrid.build('2026-12', data).weeks.flat().map((c) => [c.date, c]));
  assert.deepEqual(cells['2026-12-25'].events.map((e) => e.id), [1]);
  assert.deepEqual(cells['2026-12-26'].events, []); // 土曜
  assert.deepEqual(cells['2026-12-28'].events.map((e) => e.id), [1]);
  assert.equal(cells['2026-12-29'].holidayName, '年末年始休暇');
  assert.deepEqual(cells['2026-12-29'].events, []);
  assert.deepEqual(cells['2026-11-30'].events.map((e) => e.id), [2], '前月から続く休暇');
  assert.equal(cells['2026-12-18'].isToday, true);
});

test('6 週になる月', () => {
  assert.equal(CalendarGrid.build('2026-08', data).weeks.length, 6); // 8/1 が土曜
});

test('月の形式が不正なら例外', () => {
  assert.throws(() => CalendarGrid.build('2026/12', data));
});

test('時間の表示は PHP (Duration::format・clock) と同じ', () => {
  assert.equal(TimeFormat.minutes(425), '7:05');
  assert.equal(TimeFormat.minutes(-15), '-0:15');
  assert.equal(TimeFormat.minutes(null), '');
  assert.equal(TimeFormat.clock('2026-12-18 09:05:00', '2026-12-18'), '09:05');
  assert.equal(TimeFormat.clock('2026-12-19 01:30:00', '2026-12-18'), '翌 01:30');
  assert.equal(TimeFormat.date('2026-12-18'), '2026/12/18 (金)');
});
