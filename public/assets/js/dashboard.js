/* ダッシュボードのグラフ (Chart.js)。色は CSS 変数から読むので、テーマを切り替えると描き直す。 */
(function () {
  'use strict';
  if (!window.App) { return; }
  var boxes = document.querySelectorAll('[data-chart]');
  if (!boxes.length) { return; }

  function css(name) { return getComputedStyle(document.documentElement).getPropertyValue(name).trim(); }

  function fail(box, message) {
    var loading = box.querySelector('[data-chart-loading]');
    if (loading) { loading.hidden = true; }
    var el = document.createElement('div');
    el.className = 'chart-error';
    el.textContent = message;
    box.appendChild(el);
  }

  if (typeof window.Chart === 'undefined') {
    boxes.forEach(function (box) { fail(box, 'グラフ用のライブラリを読み込めませんでした。'); });
    return;
  }

  var charts = {};
  var cache = {};

  function base() {
    return {
      responsive: true,
      maintainAspectRatio: false,
      animation: { duration: 300 },
      plugins: {
        legend: { position: 'bottom', labels: { color: css('--c-text'), boxWidth: 12, usePointStyle: true } },
        tooltip: { mode: 'index', intersect: false }
      },
      scales: {
        x: { grid: { display: false }, ticks: { color: css('--c-text') } },
        y: { beginAtZero: true, grid: { color: css('--c-grid') }, ticks: { color: css('--c-text') } }
      }
    };
  }

  var builders = {
    overtime: function (d, box) {
      var opts = base();
      opts.scales.y.title = { display: true, text: '時間', color: css('--c-text') };
      opts.plugins.tooltip.callbacks = { label: function (c) { return c.dataset.label + ': ' + c.parsed.y + ' 時間'; } };
      var datasets = [{
        type: 'bar', label: 'あなた', data: d.mine, borderRadius: 4, maxBarThickness: 36,
        backgroundColor: d.mine.map(function (v) { return v > d.alert_hours ? css('--c-alert') : css('--c-mine'); })
      }];
      if (d.average) {
        datasets.push({ type: 'line', label: d.average_label, data: d.average, borderColor: css('--c-average'), backgroundColor: css('--c-average'), tension: .3, pointRadius: 3 });
      }
      datasets.push({ type: 'line', label: '目安 (' + d.alert_hours + ' 時間)', data: d.labels.map(function () { return d.alert_hours; }),
        borderColor: css('--c-alert'), borderDash: [6, 4], borderWidth: 1.5, pointRadius: 0, fill: false });
      var note = box.parentNode.querySelector('[data-chart-note]');
      if (note) {
        note.textContent = '平日の所定時間を超えた分の合計です。赤い棒は月 ' + d.alert_hours + ' 時間の目安を超えた月 (目安はシステム設定で変更できます)。';
      }
      return { type: 'bar', data: { labels: d.labels, datasets: datasets }, options: opts };
    },
    'department-leaves': function (d) {
      var opts = base();
      opts.scales.x.stacked = true;
      opts.scales.y.stacked = true;
      opts.scales.y.title = { display: true, text: '日数', color: css('--c-text') };
      opts.plugins.tooltip.callbacks = {
        label: function (c) { return c.dataset.label + ': ' + c.parsed.y + ' 日'; },
        footer: function (items) {
          var row = d.departments[items[0].dataIndex];
          return '在籍 ' + row.headcount + ' 名 / 有給 1 人あたり ' + row.paid_per_person + ' 日';
        }
      };
      var labels = d.departments.map(function (r) { return r.department; });
      function set(label, key, color) {
        return { label: label, data: d.departments.map(function (r) { return r[key]; }), backgroundColor: css(color), borderRadius: 3, maxBarThickness: 40 };
      }
      return { type: 'bar', data: { labels: labels, datasets: [set('有給休暇', 'paid', '--c-paid'), set('特別休暇', 'special', '--c-special'), set('欠勤', 'absence', '--c-absence')] }, options: opts };
    }
  };

  function draw(box) {
    var key = box.getAttribute('data-chart');
    if (charts[key]) { charts[key].destroy(); }
    var config = builders[key](cache[key], box);
    charts[key] = new window.Chart(box.querySelector('canvas'), config);
  }

  boxes.forEach(function (box) {
    var key = box.getAttribute('data-chart');
    App.api('GET', box.getAttribute('data-src')).then(function (json) {
      box.querySelector('[data-chart-loading]').hidden = true;
      cache[key] = json.data;
      if (key === 'department-leaves' && json.data.departments.length === 0) {
        fail(box, '部署が登録されていません。');
        return;
      }
      draw(box);
    }, function (err) { fail(box, err.message); });
  });

  document.addEventListener('themechange', function () {
    boxes.forEach(function (box) { if (cache[box.getAttribute('data-chart')]) { draw(box); } });
  });
})();
