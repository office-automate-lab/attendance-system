<?php
/**
 * @var list<array<string,mixed>> $rows @var \App\Core\Paginator $pager @var array<string,mixed> $filters
 * @var array<string,mixed> $query @var array<int,string> $departments @var list<array<string,mixed>> $types
 */
?>
<div class="page-head">
  <div><h1 class="h1">休暇一覧</h1><p class="muted"><?= is_admin() ? '全社' : '自部署' ?>の休暇申請 (期間が条件に重なるもの)。</p></div>
  <div class="actions"><a class="button" href="/reports/leaves/export<?= e(query_string($query)) ?>"><?= icon('download') ?>CSV 出力</a></div>
</div>
<form method="get" action="/reports/leaves" class="card filters" role="search" data-loading>
  <label class="field"><span class="label">期間 (から)</span><input type="date" name="from" value="<?= e($filters['from']) ?>"></label>
  <label class="field"><span class="label">期間 (まで)</span><input type="date" name="to" value="<?= e($filters['to']) ?>"></label>
  <?php if ($departments !== []): ?>
    <label class="field"><span class="label">部署</span>
      <select name="department_id"><option value="">すべて</option><?php foreach ($departments as $id => $name): ?><option value="<?= e($id) ?>"<?= selected($filters['department_id'], $id) ?>><?= e($name) ?></option><?php endforeach; ?></select>
    </label>
  <?php endif; ?>
  <label class="field"><span class="label">種類</span>
    <select name="leave_type_id"><option value="">すべて</option><?php foreach ($types as $t): ?><option value="<?= e($t['id']) ?>"<?= selected($filters['leave_type_id'], $t['id']) ?>><?= e($t['name']) ?></option><?php endforeach; ?></select>
  </label>
  <label class="field"><span class="label">状態</span>
    <select name="status"><option value="">すべて</option><?php foreach (\App\Domain\RequestStatus::options() as $k => $label): ?><option value="<?= e($k) ?>"<?= selected($filters['status'], $k) ?>><?= e($label) ?></option><?php endforeach; ?></select>
  </label>
  <label class="field"><span class="label">氏名・社員番号</span><input type="search" name="keyword" value="<?= e($filters['keyword']) ?>" maxlength="50"></label>
  <div class="filters-actions"><button type="submit" class="button"><?= icon('search') ?>検索</button><a class="button button-ghost" href="/reports/leaves">クリア</a></div>
</form>
<section class="card card-flush">
  <?php if ($rows === []): ?>
    <?= empty_state('該当する休暇はありません', '期間や条件を変えて検索してください。') ?>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table table-hover">
        <thead><tr><th>申請者</th><th>部署</th><th>種類</th><th>期間</th><th class="num">日数</th><th>状態</th><th>承認者</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="nowrap"><strong><?= e($r['user_name']) ?></strong> <span class="small muted"><?= e($r['employee_code']) ?></span></td>
              <td class="nowrap"><?= e($r['department_name'] ?? '') ?></td>
              <td class="nowrap"><?= e($r['type_name']) ?><?= $r['unit'] !== 'full' ? ' <span class="badge badge-info">' . e(\App\Domain\LeaveUnit::from($r['unit'])->label()) . '</span>' : '' ?></td>
              <td class="nowrap"><?= e(wdate($r['start_date'])) ?><?= $r['end_date'] !== $r['start_date'] ? '〜' . e(wdate($r['end_date'], false)) : '' ?></td>
              <td class="num"><?= e(days($r['days'])) ?></td>
              <td><?= status_badge($r['status']) ?></td>
              <td class="nowrap small"><?= e($r['approver_name'] ?? '') ?></td>
              <td><a class="button button-ghost button-sm" href="/leaves/<?= e($r['id']) ?>">詳細</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?= pagination($pager, $query, '/reports/leaves') ?>
