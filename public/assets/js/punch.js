/* 打刻カード: 時計の表示、打刻 (API)、状態の更新 */
(function () {
  'use strict';
  var card = document.querySelector('[data-punch-card]');
  if (!card || !window.App) { return; }
  var F = window.TimeFormat;

  // 時計はサーバーの時刻 (打刻に記録される時刻) で表示する。PC の時計のずれや、PC のタイムゾーンの違いの影響を受けない
  var clockEl = card.querySelector('[data-clock]');
  var skewMs = Number(clockEl.getAttribute('data-server-epoch')) * 1000 - Date.now();
  var utcOffsetMs = Number(clockEl.getAttribute('data-server-utc-offset')) * 1000;
  function tick() {
    var d = new Date(Date.now() + skewMs + utcOffsetMs);
    var p = function (n) { return (n < 10 ? '0' : '') + n; };
    clockEl.textContent = p(d.getUTCHours()) + ':' + p(d.getUTCMinutes()) + ':' + p(d.getUTCSeconds());
  }
  tick();
  setInterval(tick, 1000);

  function hm(m) {
    var n = Number(m) || 0;
    return Math.floor(n / 60) + ':' + (n % 60 < 10 ? '0' : '') + (n % 60);
  }
  function hhmm(dt, workDate) {
    if (F) { return F.clock(dt, workDate); }
    return dt ? String(dt).substr(11, 5) : '';
  }

  function render(s) {
    var status = card.querySelector('[data-punch-status]');
    status.className = 'status-pill status-' + s.status;
    status.textContent = s.status_label;
    card.querySelector('[data-punch-in]').textContent = hhmm(s.clock_in, s.work_date) || '--:--';
    card.querySelector('[data-punch-out]').textContent = hhmm(s.clock_out, s.work_date) || '--:--';
    var br = card.querySelector('[data-punch-break]');
    br.textContent = hm(s.break_minutes);
    if (s.on_break_since) {
      var small = document.createElement('small');
      small.textContent = ' (' + hhmm(s.on_break_since) + '〜)';
      br.appendChild(small);
    }
    card.querySelector('[data-punch-work]').textContent = s.work_label || '--:--';
    card.querySelectorAll('[data-punch]').forEach(function (b) {
      b.disabled = s.actions.indexOf(b.getAttribute('data-punch')) < 0;
    });
    var missing = card.querySelector('[data-punch-missing]');
    missing.hidden = !s.missing_clock_out_date;
    if (s.missing_clock_out_date) {
      card.querySelector('[data-punch-missing-text]').textContent = (F ? F.date(s.missing_clock_out_date) : s.missing_clock_out_date) + ' の退勤が打刻されていません。';
      card.querySelector('[data-punch-missing-link]').href = '/corrections/new?date=' + encodeURIComponent(s.missing_clock_out_date);
    }
  }

  var busy = false;
  card.querySelectorAll('[data-punch]').forEach(function (button) {
    button.addEventListener('click', function () {
      if (busy) { return; }
      var type = button.getAttribute('data-punch');
      var label = button.textContent.trim();
      var ask = type === 'clock_out'
        ? App.confirm({ title: '退勤の打刻', message: '退勤を打刻しますか？\n退勤後の訂正は勤怠修正の申請が必要です。', okLabel: '退勤する' })
        : Promise.resolve({ ok: true });
      ask.then(function (r) {
        if (!r.ok) { return; }
        busy = true;
        button.classList.add('is-loading');
        App.api('POST', '/api/attendance/punch', { type: type }).then(function (json) {
          render(json.data);
          App.toast('success', json.message || label + 'を打刻しました。');
        }, function (err) {
          App.toast('error', err.message);
          refresh();
        }).then(function () {
          busy = false;
          button.classList.remove('is-loading');
        });
      });
    });
  });

  // 勤務中の実働時間などを 1 分ごとに更新する (画面が表示されているときだけ)
  function refresh() {
    App.api('GET', '/api/attendance/today').then(function (json) { render(json.data); }, function () { /* 次の更新で再試行 */ });
  }
  setInterval(function () { if (!document.hidden && !busy) { refresh(); } }, 60000);
})();
