<?php
/**
 * @var ?array<string,mixed> $user @var array<string,mixed> $values @var array<string,string> $errors
 * @var array<int,string> $departments @var ?string $tempPassword @var ?array<string,mixed> $balance @var bool $isSelf
 */
use App\Domain\Role;
$isNew = $user === null;
?>
<div class="page-head">
  <div><div class="breadcrumb"><a href="/admin/users">社員管理</a> / <?= $isNew ? '新規登録' : e($user['name']) ?></div>
    <h1 class="h1"><?= $isNew ? '社員の登録' : e($user['name']) ?><?php if (!$isNew): ?> <?= (int) $user['is_active'] ? badge('有効', 'success') : badge('無効', 'neutral') ?><?php endif; ?></h1></div>
</div>
<?php if ($tempPassword !== null): ?>
  <div class="alert alert-warning" role="alert">
    <strong>仮パスワード: <code class="temp-password"><?= e($tempPassword) ?></code></strong><br>
    この画面を離れると二度と表示されません。本人に安全な方法で伝え、ログイン後に変更してもらってください。
  </div>
<?php endif; ?>
<div class="detail-grid">
  <div class="card">
    <?php if ($errors !== []): ?><div class="alert alert-error" role="alert" tabindex="-1" data-autofocus>入力内容を確認してください。</div><?php endif; ?>
    <form method="post" action="<?= $isNew ? '/admin/users' : '/admin/users/' . e($user['id']) ?>" class="form-grid" data-loading novalidate>
      <?= csrf_field() ?>
      <label class="field"><span class="label">社員番号<span class="req">必須</span></span>
        <input type="text" name="employee_code" value="<?= e($values['employee_code'] ?? '') ?>" maxlength="20" required<?= invalid($errors, 'employee_code') ?>><?= field_error($errors, 'employee_code') ?></label>
      <label class="field"><span class="label">入社日<span class="req">必須</span></span>
        <input type="date" name="hire_date" value="<?= e($values['hire_date'] ?? '') ?>" required<?= invalid($errors, 'hire_date') ?>>
        <span class="hint">有給休暇の付与 (勤続月数) の基準になります。</span><?= field_error($errors, 'hire_date') ?></label>
      <label class="field"><span class="label">氏名<span class="req">必須</span></span>
        <input type="text" name="name" value="<?= e($values['name'] ?? '') ?>" maxlength="50" required autocomplete="off"<?= invalid($errors, 'name') ?>><?= field_error($errors, 'name') ?></label>
      <label class="field"><span class="label">フリガナ</span>
        <input type="text" name="name_kana" value="<?= e($values['name_kana'] ?? '') ?>" maxlength="50" autocomplete="off"<?= invalid($errors, 'name_kana') ?>><?= field_error($errors, 'name_kana') ?></label>
      <label class="field span-2"><span class="label">メールアドレス (ログイン ID)<span class="req">必須</span></span>
        <input type="email" name="email" value="<?= e($values['email'] ?? '') ?>" maxlength="190" required autocomplete="off"<?= invalid($errors, 'email') ?>><?= field_error($errors, 'email') ?></label>
      <label class="field"><span class="label">部署</span>
        <select name="department_id"<?= invalid($errors, 'department_id') ?>><option value="">未所属</option><?php foreach ($departments as $id => $name): ?><option value="<?= e($id) ?>"<?= selected($values['department_id'] ?? '', $id) ?>><?= e($name) ?></option><?php endforeach; ?></select>
        <?= field_error($errors, 'department_id') ?></label>
      <label class="field"><span class="label">権限<span class="req">必須</span></span>
        <select name="role"<?= invalid($errors, 'role') ?>><?php foreach (Role::options() as $k => $label): ?><option value="<?= e($k) ?>"<?= selected($values['role'] ?? 'employee', $k) ?>><?= e($label) ?></option><?php endforeach; ?></select>
        <span class="hint">承認者は自部署の申請を、システム管理者は全社の申請を承認できます。</span><?= field_error($errors, 'role') ?></label>
      <?php if ($isNew): ?>
        <label class="field span-2"><span class="label">初期パスワード<span class="req">必須</span></span>
          <input type="password" name="password" minlength="10" maxlength="72" required autocomplete="new-password"<?= invalid($errors, 'password') ?>>
          <span class="hint">10〜72 文字。英字と数字を両方含めてください。</span><?= field_error($errors, 'password') ?></label>
      <?php endif; ?>
      <div class="form-actions span-2"><a class="button" href="/admin/users">一覧へ戻る</a><button type="submit" class="button button-primary"><?= $isNew ? '登録する' : '保存する' ?></button></div>
    </form>
  </div>
  <?php if (!$isNew): ?>
    <aside class="card">
      <h2 class="h3">アカウント</h2>
      <dl class="meta-list">
        <dt>最終ログイン</dt><dd><?= e(sdatetime($user['last_login_at'])) ?: '-' ?></dd>
        <dt>ロック</dt><dd><?= $user['locked_until'] !== null && $user['locked_until'] > date('Y-m-d H:i:s') ? e(sdatetime($user['locked_until'])) . ' まで' : 'なし' ?></dd>
        <dt>有給残日数</dt><dd><a href="/admin/leave-grants/<?= e($user['id']) ?>"><?= e(days($balance['remaining'] ?? 0)) ?> 日</a></dd>
      </dl>
      <div class="action-list">
        <form method="post" action="/admin/users/<?= e($user['id']) ?>/reset-password"><?= csrf_field() ?>
          <button type="submit" class="button button-block" data-confirm="<?= e($user['name']) ?> さんのパスワードを再設定し、仮パスワードを発行しますか？ 現在のパスワードは使えなくなります。"><?= icon('key') ?>パスワードを再設定</button></form>
        <?php if ($user['locked_until'] !== null): ?>
          <form method="post" action="/admin/users/<?= e($user['id']) ?>/unlock"><?= csrf_field() ?><button type="submit" class="button button-block">ロックを解除</button></form>
        <?php endif; ?>
        <?php if (!$isSelf): ?>
          <?php if ((int) $user['is_active']): ?>
            <form method="post" action="/admin/users/<?= e($user['id']) ?>/deactivate"><?= csrf_field() ?>
              <button type="submit" class="button button-danger-ghost button-block" data-confirm="<?= e($user['name']) ?> さんを無効にしますか？ ログインできなくなり、ログイン中の画面も終了します。勤怠・休暇の記録は残ります。">無効にする</button></form>
          <?php else: ?>
            <form method="post" action="/admin/users/<?= e($user['id']) ?>/activate"><?= csrf_field() ?><button type="submit" class="button button-block">有効に戻す</button></form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
      <p class="muted small">社員を削除する機能はありません (勤怠・休暇の記録を残すため)。退職者は無効にしてください。</p>
    </aside>
  <?php endif; ?>
</div>
