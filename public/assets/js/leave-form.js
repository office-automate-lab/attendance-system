/* 休暇申請フォーム: 種類に応じた半休の可否、日数の目安、有給の残日数チェック (確定はサーバー側) */
(function () {
  'use strict';
  var form = document.querySelector('[data-leave-form]');
  if (!form || !window.LeaveDays) { return; }
  var calendar = JSON.parse(form.getAttribute('data-calendar') || '{}');
  var available = parseFloat(form.getAttribute('data-available') || '0');
  var start = form.querySelector('[data-start]');
  var end = form.querySelector('[data-end]');
  var endField = form.querySelector('[data-end-field]');
  var estimate = form.querySelector('[data-estimate]');

  function selectedType() { return form.querySelector('input[name="leave_type_id"]:checked'); }
  function selectedUnit() { var u = form.querySelector('input[name="unit"]:checked'); return u ? u.value : 'full'; }

  function show(html, warning) {
    estimate.classList.toggle('is-warning', !!warning);
    estimate.textContent = '';
    html.forEach(function (part) {
      var el = document.createElement(part.strong ? 'strong' : 'span');
      el.textContent = part.text;
      estimate.appendChild(el);
    });
  }

  function update() {
    var type = selectedType();
    var halfAllowed = type ? type.getAttribute('data-half') === '1' : true;
    form.querySelectorAll('[data-unit]').forEach(function (r) {
      if (r.value !== 'full') {
        r.disabled = !halfAllowed;
        if (!halfAllowed && r.checked) { form.querySelector('[data-unit][value="full"]').checked = true; }
      }
    });
    var unit = selectedUnit();
    var half = unit !== 'full';
    endField.hidden = half;
    if (half && start.value) { end.value = start.value; }
    if (!half && start.value && (!end.value || end.value < start.value)) { end.value = start.value; }
    if (!start.value || !end.value) {
      show([{ text: '日付を選ぶと、休日・祝日を除いた日数の目安を表示します。' }]);
      return;
    }
    var r = LeaveDays.count(start.value, end.value, unit, calendar);
    if (r.error) { show([{ text: r.error }], true); return; }
    if (r.days === 0) { show([{ text: '期間内に営業日がありません (休日・祝日は数えません)。' }], true); return; }
    var parts = [{ text: '日数の目安: ' }, { text: r.days + ' 日', strong: true }];
    var warning = false;
    if (type && type.getAttribute('data-category') === 'paid') {
      var after = Math.round((available - r.days) * 10) / 10;
      parts.push({ text: ' (申請後に申請できる残り ' + after + ' 日)' });
      if (after < 0) {
        parts.push({ text: ' 残日数が足りません。' });
        warning = true;
      }
    }
    show(parts, warning);
  }

  form.addEventListener('change', update);
  start.addEventListener('input', update);
  end.addEventListener('input', update);
  update();
})();
