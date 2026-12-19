/* 承認・却下 (API)。承認一覧では行を消して件数を更新し、詳細画面では再読み込みする。 */
(function () {
  'use strict';
  if (!window.App) { return; }

  function updateCounts(pending) {
    if (!pending) { return; }
    ['leaves', 'corrections'].forEach(function (k) {
      var el = document.querySelector('[data-count="' + k + '"]');
      if (el) { el.textContent = pending[k]; }
    });
    var badge = document.querySelector('[data-pending-badge]');
    if (badge) {
      var total = pending.leaves + pending.corrections;
      badge.textContent = total;
      badge.hidden = total === 0;
    }
  }

  document.addEventListener('click', function (e) {
    var button = e.target.closest('[data-decide]');
    if (!button) { return; }
    var action = button.getAttribute('data-decide');
    var kind = button.getAttribute('data-kind');
    var id = button.getAttribute('data-id');
    var label = button.getAttribute('data-label') || 'この申請';
    var approve = action === 'approve';
    App.confirm({
      title: approve ? '承認の確認' : '却下の確認',
      message: label + ' を' + (approve ? '承認' : '却下') + 'しますか？',
      okLabel: approve ? '承認する' : '却下する',
      danger: !approve,
      input: { label: approve ? 'コメント (任意)' : '却下の理由', required: !approve, placeholder: approve ? '' : '例: 繁忙期のため日程を調整してください' }
    }).then(function (r) {
      if (!r.ok) { return; }
      var row = button.closest('[data-row]');
      var buttons = row ? row.querySelectorAll('[data-decide]') : [button];
      buttons.forEach(function (b) { b.disabled = true; });
      button.classList.add('is-loading');
      App.api('POST', '/api/approvals/' + kind + '/' + id + '/' + action, { comment: r.value }).then(function (json) {
        App.toast('success', json.message);
        updateCounts(json.data.pending);
        if (button.hasAttribute('data-reload') || !row) {
          setTimeout(function () { window.location.reload(); }, 600);
          return;
        }
        row.classList.add('is-removing');
        setTimeout(function () {
          var tbody = row.parentNode;
          tbody.removeChild(row);
          if (!tbody.querySelector('tr')) { window.location.reload(); }
        }, 300);
      }, function (err) {
        App.toast('error', err.message);
        buttons.forEach(function (b) { b.disabled = false; });
        button.classList.remove('is-loading');
      });
    });
  });
})();
