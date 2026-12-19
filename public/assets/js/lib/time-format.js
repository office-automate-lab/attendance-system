/* 時間の表示 (ブラウザと Node のテストで共通)。PHP 側の Duration::format / clock() と同じ表記にする。 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) { module.exports = factory(); } else { root.TimeFormat = factory(); }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  /** 分 → "7:30" (マイナスは "-0:15") */
  function minutes(m) {
    if (m === null || m === undefined || m === '' || isNaN(Number(m))) { return ''; }
    var n = Math.trunc(Number(m));
    var sign = n < 0 ? '-' : '';
    n = Math.abs(n);
    var mm = n % 60;
    return sign + Math.floor(n / 60) + ':' + (mm < 10 ? '0' : '') + mm;
  }

  /** "2026-04-01 09:05:00" → "09:05"。勤務日より後の日付なら "翌 01:30" */
  function clock(datetime, workDate) {
    if (!datetime) { return ''; }
    var m = /^(\d{4}-\d{2}-\d{2})[ T](\d{2}):(\d{2})/.exec(String(datetime));
    if (!m) { return ''; }
    var prefix = workDate && m[1] > workDate ? '翌 ' : '';
    return prefix + m[2] + ':' + m[3];
  }

  var WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

  /** "2026-04-01" → "2026/04/01 (水)" */
  function date(ymd) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || ''));
    if (!m) { return ''; }
    var dow = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3])).getUTCDay();
    return m[1] + '/' + m[2] + '/' + m[3] + ' (' + WEEKDAYS[dow] + ')';
  }

  return { minutes: minutes, clock: clock, date: date, WEEKDAYS: WEEKDAYS };
});
