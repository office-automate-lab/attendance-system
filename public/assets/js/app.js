/*
 * 共通の画面動作: テーマ切り替え、モバイルメニュー、トースト、確認ダイアログ、
 * 送信中の表示と二重送信の防止、API 呼び出し。
 * 他のスクリプトからは window.App.toast() / App.confirm() / App.api() を使う。
 */
(function () {
  'use strict';

  var App = {};
  window.App = App;

  // ---------- ライト/ダークモード ----------
  document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
    button.addEventListener('click', function () {
      var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try { localStorage.setItem('theme', next); } catch (e) { /* 保存できなくても切り替えは有効 */ }
      document.dispatchEvent(new CustomEvent('themechange', { detail: { theme: next } }));
    });
  });

  // ---------- モバイルのサイドメニュー ----------
  var toggle = document.querySelector('[data-sidebar-toggle]');
  function setSidebar(open) {
    document.body.classList.toggle('sidebar-open', open);
    if (toggle) { toggle.setAttribute('aria-expanded', open ? 'true' : 'false'); }
  }
  if (toggle) {
    toggle.addEventListener('click', function () { setSidebar(!document.body.classList.contains('sidebar-open')); });
  }
  document.querySelectorAll('[data-sidebar-close]').forEach(function (el) {
    el.addEventListener('click', function () { setSidebar(false); });
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { setSidebar(false); } });

  // ---------- トースト ----------
  var region = document.getElementById('toast-region');

  function dismiss(toast) {
    if (!toast || toast.classList.contains('is-leaving')) { return; }
    toast.classList.add('is-leaving');
    setTimeout(function () { if (toast.parentNode) { toast.parentNode.removeChild(toast); } }, 220);
  }

  function arm(toast) {
    var close = toast.querySelector('[data-toast-close]');
    if (close) { close.addEventListener('click', function () { dismiss(toast); }); }
    var isError = toast.classList.contains('toast-error') || toast.classList.contains('toast-warning');
    setTimeout(function () { dismiss(toast); }, isError ? 10000 : 5000);
  }

  /** type: success | error | warning | info */
  App.toast = function (type, message) {
    if (!region) { return; }
    var toast = document.createElement('div');
    toast.className = 'toast toast-' + type;
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
    var text = document.createElement('span');
    text.className = 'toast-message';
    text.textContent = message;
    var close = document.createElement('button');
    close.type = 'button';
    close.className = 'toast-close';
    close.setAttribute('data-toast-close', '');
    close.setAttribute('aria-label', '閉じる');
    close.textContent = '×';
    toast.appendChild(text);
    toast.appendChild(close);
    region.appendChild(toast);
    arm(toast);
  };
  document.querySelectorAll('[data-toast]').forEach(arm);

  // ---------- 確認ダイアログ ----------
  var dialog = document.getElementById('confirm-dialog');

  /**
   * @param opts {title, message, okLabel, danger, input: {label, required, placeholder}}
   * @return Promise<{ok: boolean, value: string}>
   */
  App.confirm = function (opts) {
    opts = opts || {};
    if (!dialog || typeof dialog.showModal !== 'function') {
      return Promise.resolve({ ok: window.confirm(opts.message || '実行しますか？'), value: '' });
    }
    var title = dialog.querySelector('.dialog-title');
    var message = dialog.querySelector('[data-dialog-message]');
    var inputWrap = dialog.querySelector('[data-dialog-input]');
    var inputLabel = dialog.querySelector('[data-dialog-input-label]');
    var textarea = dialog.querySelector('[data-dialog-textarea]');
    var error = dialog.querySelector('[data-dialog-error]');
    var ok = dialog.querySelector('[data-dialog-ok]');
    title.textContent = opts.title || '確認';
    message.textContent = opts.message || '';
    ok.textContent = opts.okLabel || 'OK';
    ok.className = 'button ' + (opts.danger ? 'button-danger' : 'button-primary');
    error.hidden = true;
    textarea.value = '';
    if (opts.input) {
      inputWrap.hidden = false;
      inputLabel.textContent = opts.input.label || 'コメント';
      textarea.placeholder = opts.input.placeholder || '';
    } else {
      inputWrap.hidden = true;
    }

    return new Promise(function (resolve) {
      function onClose() {
        // 直前のダイアログの close イベントが遅れて届くことがある (すぐに次を開いた場合)。開いている間は無視する
        if (dialog.open) { return; }
        dialog.removeEventListener('close', onClose);
        resolve({ ok: dialog.returnValue === 'ok', value: textarea.value.trim() });
      }
      function onOk(e) {
        if (opts.input && opts.input.required && textarea.value.trim() === '') {
          e.preventDefault();
          error.textContent = (opts.input.label || 'コメント') + 'を入力してください。';
          error.hidden = false;
          textarea.focus();
        }
      }
      ok.onclick = onOk;
      dialog.addEventListener('close', onClose);
      dialog.returnValue = '';
      dialog.showModal();
      (opts.input ? textarea : dialog.querySelector('[data-dialog-cancel]')).focus();
    });
  };

  // ---------- 送信中の表示・確認・二重送信の防止 ----------
  var loadingBar = document.getElementById('page-loading');
  App.loading = function (on) { if (loadingBar) { loadingBar.hidden = !on; } };

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() === 'dialog') { return; }
    var submitter = e.submitter || form.querySelector('[type="submit"]');
    var question = submitter && submitter.getAttribute('data-confirm');
    if (question && form.dataset.confirmed !== '1') {
      e.preventDefault();
      App.confirm({
        title: '確認',
        message: question,
        okLabel: submitter.textContent.trim() || 'OK',
        danger: submitter.className.indexOf('danger') >= 0
      }).then(function (result) {
        if (!result.ok) { return; }
        form.dataset.confirmed = '1';
        if (typeof form.requestSubmit === 'function') { form.requestSubmit(submitter); } else { form.submit(); }
      });
      return;
    }
    form.dataset.confirmed = '';
    if (form.dataset.submitting === '1') { e.preventDefault(); return; }
    if (form.method.toLowerCase() === 'post' || form.hasAttribute('data-loading')) {
      form.dataset.submitting = '1';
      if (submitter) { submitter.classList.add('is-loading'); }
      App.loading(true);
      // 画面が切り替わらなかった場合 (ダウンロードなど) に備えて元に戻す
      setTimeout(function () {
        form.dataset.submitting = '';
        if (submitter) { submitter.classList.remove('is-loading'); }
        App.loading(false);
      }, 8000);
    }
  });

  // ブラウザの「戻る」でキャッシュから表示されたとき、送信中の表示を消す
  window.addEventListener('pageshow', function () {
    App.loading(false);
    document.querySelectorAll('.is-loading').forEach(function (el) { el.classList.remove('is-loading'); });
    document.querySelectorAll('form[data-submitting="1"]').forEach(function (f) { f.dataset.submitting = ''; });
  });

  // 値を変えたらすぐ送信する入力 (月の切り替えなど)
  document.querySelectorAll('[data-autosubmit]').forEach(function (input) {
    input.addEventListener('change', function () {
      if (input.value && input.form) { App.loading(true); input.form.submit(); }
    });
  });

  // 勤怠修正: 勤務日を変えたら、その日の記録を読み込み直す
  var correctionDate = document.querySelector('[data-correction-date]');
  if (correctionDate) {
    correctionDate.addEventListener('change', function () {
      if (/^\d{4}-\d{2}-\d{2}$/.test(correctionDate.value)) {
        App.loading(true);
        window.location.href = '/corrections/new?date=' + encodeURIComponent(correctionDate.value);
      }
    });
  }

  // エラー表示へフォーカス
  var alertBox = document.querySelector('[data-autofocus]');
  if (alertBox) { alertBox.focus(); }

  // ユーザーメニューの外側クリックで閉じる
  document.addEventListener('click', function (e) {
    document.querySelectorAll('details.user-menu[open]').forEach(function (d) {
      if (!d.contains(e.target)) { d.removeAttribute('open'); }
    });
  });

  // ---------- API ----------
  var tokenMeta = document.querySelector('meta[name="csrf-token"]');

  /**
   * JSON API を呼ぶ。失敗時は Error (message, status, fields) で reject する。
   * @param method 'GET' | 'POST'
   * @param data POST の値 (オブジェクト)
   */
  App.api = function (method, url, data) {
    var init = {
      method: method,
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch' }
    };
    if (method === 'POST') {
      init.headers['X-CSRF-Token'] = tokenMeta ? tokenMeta.content : '';
      init.headers['Content-Type'] = 'application/x-www-form-urlencoded; charset=UTF-8';
      init.body = new URLSearchParams(data || {}).toString();
    }
    return fetch(url, init).then(function (res) {
      return res.json().catch(function () { return null; }).then(function (json) {
        if (res.ok && json && json.ok) { return json; }
        var message = json && json.error && json.error.message ? json.error.message : '通信に失敗しました (' + res.status + ')。';
        var err = new Error(message);
        err.status = res.status;
        err.fields = json && json.error ? json.error.fields || {} : {};
        if (res.status === 401) {
          setTimeout(function () { window.location.href = '/login'; }, 1500);
        }
        throw err;
      });
    }, function () {
      var err = new Error('サーバーに接続できません。ネットワークを確認してください。');
      err.status = 0;
      throw err;
    });
  };
})();
