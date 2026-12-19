/*
 * 休暇カレンダーの月表示 (日曜始まり 6 週以内) を組み立てる。ブラウザと Node のテストで共通。
 * 休暇は営業日のセルにだけ載せる (休日は休暇日数に数えないため)。
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) { module.exports = factory(); } else { root.CalendarGrid = factory(); }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var DAY = 86400000;

  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function ymd(t) { var d = new Date(t); return d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate()); }

  /**
   * @param month "2026-04"
   * @param data {weekly_holidays:number[], holidays:{[ymd]:string}, events:Array<{start,end}>, today:string}
   * @return {title:string, weeks: Array<Array<{date, day, inMonth, isHoliday, holidayName, isToday, events}>>}
   */
  function build(month, data) {
    var m = /^(\d{4})-(\d{2})$/.exec(String(month));
    if (!m) { throw new Error('月の形式が正しくありません: ' + month); }
    var y = +m[1];
    var mo = +m[2] - 1;
    var first = Date.UTC(y, mo, 1);
    var last = Date.UTC(y, mo + 1, 0);
    var start = first - new Date(first).getUTCDay() * DAY;
    var end = last + (6 - new Date(last).getUTCDay()) * DAY;
    var weekly = data.weekly_holidays || [];
    var holidays = data.holidays || {};
    var events = data.events || [];
    var weeks = [];
    var week = [];
    for (var t = start; t <= end; t += DAY) {
      var date = ymd(t);
      var dow = new Date(t).getUTCDay();
      var holidayName = Object.prototype.hasOwnProperty.call(holidays, date) ? holidays[date] : null;
      var isHoliday = holidayName !== null || weekly.indexOf(dow) >= 0;
      week.push({
        date: date,
        day: new Date(t).getUTCDate(),
        dow: dow,
        inMonth: t >= first && t <= last,
        isHoliday: isHoliday,
        holidayName: holidayName,
        isToday: date === data.today,
        events: isHoliday ? [] : events.filter(function (e) { return e.start <= date && e.end >= date; })
      });
      if (week.length === 7) { weeks.push(week); week = []; }
    }
    return { title: y + '年' + (mo + 1) + '月', weeks: weeks };
  }

  return { build: build };
});
