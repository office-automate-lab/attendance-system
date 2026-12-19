/*
 * 休暇日数の目安 (ブラウザと Node のテストで共通)。
 * サーバー側の App\Domain\LeaveDayCounter と同じ規則。両方を tests/fixtures/leave-days.json で検証する。
 *   - 期間内の営業日 (定休曜日・祝日・会社休日を除く) を数える
 *   - 半休は 0.5 日、開始日と終了日が同じ日のときだけ
 *   - 1 回の申請は 31 日以内
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) { module.exports = factory(); } else { root.LeaveDays = factory(); }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var MAX_SPAN_DAYS = 31;
  var DAY = 86400000;

  function parse(ymd) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || ''));
    if (!m) { return null; }
    var t = Date.UTC(+m[1], +m[2] - 1, +m[3]);
    var d = new Date(t);
    // 2026-02-30 のような存在しない日付を弾く
    if (d.getUTCFullYear() !== +m[1] || d.getUTCMonth() !== +m[2] - 1 || d.getUTCDate() !== +m[3]) { return null; }
    return t;
  }

  function format(t) {
    var d = new Date(t);
    var mm = d.getUTCMonth() + 1;
    var dd = d.getUTCDate();
    return d.getUTCFullYear() + '-' + (mm < 10 ? '0' : '') + mm + '-' + (dd < 10 ? '0' : '') + dd;
  }

  /** @param calendar {weeklyHolidays: number[], holidays: {[ymd]: string}} */
  function isHoliday(ymd, calendar) {
    if (calendar.holidays && Object.prototype.hasOwnProperty.call(calendar.holidays, ymd)) { return true; }
    var t = parse(ymd);
    return (calendar.weeklyHolidays || []).indexOf(new Date(t).getUTCDay()) >= 0;
  }

  /**
   * @return {{days: number}|{error: string}}
   */
  function count(start, end, unit, calendar) {
    var s = parse(start);
    var e = parse(end);
    if (s === null || e === null) { return { error: '日付を正しく入力してください。' }; }
    if (e < s) { return { error: '終了日は開始日以降の日付にしてください。' }; }
    if ((e - s) / DAY + 1 > MAX_SPAN_DAYS) { return { error: '1 回の申請は ' + MAX_SPAN_DAYS + ' 日以内にしてください。' }; }
    var half = unit === 'am' || unit === 'pm';
    if (half && start !== end) { return { error: '半休は 1 日だけ指定できます (開始日と終了日を同じ日にしてください)。' }; }
    var n = 0;
    for (var t = s; t <= e; t += DAY) {
      if (!isHoliday(format(t), calendar)) { n++; }
    }
    return { days: half ? n * 0.5 : n };
  }

  return { count: count, isHoliday: isHoliday, MAX_SPAN_DAYS: MAX_SPAN_DAYS };
});
