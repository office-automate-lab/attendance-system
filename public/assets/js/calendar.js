/* 休暇カレンダー: 月を切り替えて /api/leaves/calendar から読み込み、CalendarGrid で描く */
(function () {
  'use strict';
  var root = document.querySelector('[data-calendar]');
  if (!root || !window.App || !window.CalendarGrid) { return; }
  var body = root.querySelector('[data-cal-body]');
  var title = root.querySelector('[data-cal-title]');
  var error = root.querySelector('[data-cal-error]');
  var dept = root.querySelector('[data-cal-department]');
  var month = root.getAttribute('data-month');
  var initialMonth = month;
  var current = null;
  var seq = 0;

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (text !== undefined) { e.textContent = text; }
    return e;
  }

  function chip(ev) {
    var a = el('a', 'leave-chip leave-' + ev.category + (ev.status === 'pending' ? ' is-pending' : '') + (ev.mine ? ' is-mine' : ''));
    var unit = ev.unit === 'full' ? '' : ' (' + ev.unit_label + ')';
    a.textContent = ev.user_name + unit;
    a.title = ev.user_name + ' ・ ' + ev.type + unit + (ev.department ? ' ・ ' + ev.department : '') + (ev.status === 'pending' ? ' ・ 申請中' : '');
    if (ev.mine) { a.href = '/leaves/' + ev.id; }
    return a;
  }

  function render(data) {
    var grid = CalendarGrid.build(data.month, data);
    title.textContent = grid.title;
    var wrap = el('div', 'cal-grid');
    wrap.setAttribute('role', 'grid');
    ['日', '月', '火', '水', '木', '金', '土'].forEach(function (d) { wrap.appendChild(el('div', 'cal-dow', d)); });
    var count = 0;
    grid.weeks.forEach(function (week) {
      week.forEach(function (c) {
        var cell = el('div', 'cal-cell' + (c.inMonth ? '' : ' is-outside') + (c.isHoliday ? ' is-holiday' : '') + (c.isToday ? ' is-today' : ''));
        cell.setAttribute('role', 'gridcell');
        var day = el('div', 'cal-day');
        day.appendChild(el('span', '', String(c.day)));
        if (c.holidayName) { day.appendChild(el('span', 'cal-holiday', c.holidayName)); }
        cell.appendChild(day);
        c.events.forEach(function (ev) { cell.appendChild(chip(ev)); if (c.inMonth) { count++; } });
        wrap.appendChild(cell);
      });
    });
    body.textContent = '';
    body.appendChild(wrap);
    if (count === 0) { body.appendChild(el('p', 'cal-empty muted', 'この月の休暇はありません。')); }
  }

  function load(m) {
    var my = ++seq;
    error.hidden = true;
    body.classList.add('is-loading');
    var url = '/api/leaves/calendar?month=' + encodeURIComponent(m) + (dept && dept.value ? '&department_id=' + encodeURIComponent(dept.value) : '');
    App.api('GET', url).then(function (json) {
      if (my !== seq) { return; }
      current = json.data;
      month = current.month;
      render(current);
      var q = '?month=' + month + (dept && dept.value ? '&department_id=' + dept.value : '');
      history.replaceState(null, '', '/leaves/calendar' + q);
    }, function (err) {
      if (my !== seq) { return; }
      error.textContent = err.message;
      error.hidden = false;
    }).then(function () { if (my === seq) { body.classList.remove('is-loading'); } });
  }

  root.querySelector('[data-cal-prev]').addEventListener('click', function () { load(current ? current.prev : month); });
  root.querySelector('[data-cal-next]').addEventListener('click', function () { load(current ? current.next : month); });
  root.querySelector('[data-cal-today]').addEventListener('click', function () { load(current ? current.today.substr(0, 7) : initialMonth); });
  if (dept) { dept.addEventListener('change', function () { load(month); }); }
  load(month);
})();
