<?php /** @var array<string,string> $errors */ ?>
<div class="page-head"><div><h1 class="h1">パスワード変更</h1><p class="muted">変更すると、他の端末 (スマートフォンなど) ではログアウトされます。</p></div></div>
<div class="card narrow">
  <form method="post" action="/account/password" class="form-stack" data-loading novalidate>
    <?= csrf_field() ?>
    <label class="field">
      <span class="label">現在のパスワード</span>
      <input type="password" name="current_password" required autocomplete="current-password" maxlength="72"<?= invalid($errors, 'current_password') ?>>
      <?= field_error($errors, 'current_password') ?>
    </label>
    <label class="field">
      <span class="label">新しいパスワード</span>
      <input type="password" name="new_password" required autocomplete="new-password" minlength="10" maxlength="72"<?= invalid($errors, 'new_password') ?>>
      <span class="hint">10〜72 文字。英字と数字を両方含めてください。</span>
      <?= field_error($errors, 'new_password') ?>
    </label>
    <label class="field">
      <span class="label">新しいパスワード (確認)</span>
      <input type="password" name="new_password_confirmation" required autocomplete="new-password" maxlength="72"<?= invalid($errors, 'new_password_confirmation') ?>>
      <?= field_error($errors, 'new_password_confirmation') ?>
    </label>
    <div class="form-actions"><a class="button" href="/">キャンセル</a><button type="submit" class="button button-primary">変更する</button></div>
  </form>
</div>
