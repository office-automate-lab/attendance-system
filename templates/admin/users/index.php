<?php /** @var list<array<string,mixed>> $rows @var \App\Core\Paginator $pager @var array<string,mixed> $filters @var array<int,string> $departments */
use App\Domain\Role;
?>
<div class="page-head">
  <div><h1 class="h1">社員管理</h1><p class="muted">社員の登録・編集・無効化と、権限 (一般社員 / 承認者 / システム管理者) の設定を行います。</p></div>
  <div class="actions"><a class="button button-primary" href="/admin/users/new"><?= icon('plus') ?>社員を登録</a></div>
</div>
<form method="get" action="/admin/users" class="card filters" role="search">
  <label class="field"><span class="label">氏名・フリガナ・メール・社員番号</span><input type="search" name="keyword" value="<?= e($filters['keyword']) ?>" maxlength="50"></label>
  <label class="field"><span class="label">部署</span>
    <select name="department_id"><option value="">すべて</option><?php foreach ($departments as $id => $name): ?><option value="<?= e($id) ?>"<?= selected($filters['department_id'], $id) ?>><?= e($name) ?></option><?php endforeach; ?></select>
  </label>
  <label class="field"><span class="label">権限</span>
    <select name="role"><option value="">すべて</option><?php foreach (Role::options() as $k => $label): ?><option value="<?= e($k) ?>"<?= selected($filters['role'], $k) ?>><?= e($label) ?></option><?php endforeach; ?></select>
  </label>
  <label class="field"><span class="label">状態</span>
    <select name="status"><option value="active"<?= selected($filters['status'], 'active') ?>>有効</option><option value="inactive"<?= selected($filters['status'], 'inactive') ?>>無効</option><option value="all"<?= selected($filters['status'], 'all') ?>>すべて</option></select>
  </label>
  <div class="filters-actions"><button type="submit" class="button"><?= icon('search') ?>検索</button><a class="button button-ghost" href="/admin/users">クリア</a></div>
</form>
<section class="card card-flush">
  <?php if ($rows === []): ?>
    <?= empty_state('該当する社員がいません', '条件を変えるか、社員を登録してください。', '<a class="button" href="/admin/users/new">社員を登録</a>') ?>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table table-hover">
        <thead><tr><th>社員番号</th><th>氏名</th><th>部署</th><th>権限</th><th>入社日</th><th>最終ログイン</th><th>状態</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $u): ?>
            <tr class="<?= (int) $u['is_active'] ? '' : 'is-muted' ?>">
              <td class="nowrap muted"><?= e($u['employee_code']) ?></td>
              <td class="nowrap"><strong><?= e($u['name']) ?></strong><br><span class="small muted"><?= e($u['email']) ?></span></td>
              <td class="nowrap"><?= e($u['department_name'] ?? '未所属') ?></td>
              <td><?= badge(Role::from($u['role'])->label(), $u['role'] === 'admin' ? 'danger' : ($u['role'] === 'approver' ? 'info' : 'neutral')) ?></td>
              <td class="nowrap"><?= e(wdate($u['hire_date'])) ?></td>
              <td class="nowrap small muted"><?= e(sdatetime($u['last_login_at'])) ?: '-' ?></td>
              <td><?= (int) $u['is_active'] ? badge('有効', 'success') : badge('無効', 'neutral') ?><?= $u['locked_until'] !== null && $u['locked_until'] > date('Y-m-d H:i:s') ? ' ' . badge('ロック中', 'danger') : '' ?></td>
              <td class="nowrap"><a class="button button-ghost button-sm" href="/admin/users/<?= e($u['id']) ?>/edit">編集</a><a class="button button-ghost button-sm" href="/admin/leave-grants/<?= e($u['id']) ?>">有給</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<p class="muted small"><?= e($pager->total) ?> 人中 <?= e($pager->from()) ?>〜<?= e($pager->to()) ?> 人を表示</p>
<?= pagination($pager, $filters, '/admin/users') ?>
