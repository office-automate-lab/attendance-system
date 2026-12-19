<?php
/**
 * @var list<array<string,mixed>> $rows @var array<int,array<string,float>> $leaves @var \App\Core\Paginator $pager
 * @var string $month @var array<string,mixed> $filters @var array<string,mixed> $query @var array<int,string> $departments
 * @var int $alertMinutes @var int $scheduledDays
 */
?>
<div class="page-head">
  <div><h1 class="h1">勤怠一覧</h1><p class="muted"><?= is_admin() ? '全社' : '自部署' ?>の月間集計 (所定の営業日 <?= e($scheduledDays) ?> 日)。残業が <?= e(hm($alertMinutes)) ?> 以上の社員を強調表示します。</p></div>
  <div class="actions"><a class="button" href="/reports/attendance/export<?= e(query_string($query)) ?>"><?= icon('download') ?>CSV 出力</a></div>
</div>
<form method="get" action="/reports/attendance" class="card filters" role="search" data-loading>
  <label class="field"><span class="label">対象月</span><input type="month" name="month" value="<?= e($month) ?>"></label>
  <?php if ($departments !== []): ?>
    <label class="field"><span class="label">部署</span>
      <select name="department_id"><option value="">すべて</option><?php foreach ($departments as $id => $name): ?><option value="<?= e($id) ?>"<?= selected($filters['department_id'], $id) ?>><?= e($name) ?></option><?php endforeach; ?></select>
    </label>
  <?php endif; ?>
  <label class="field"><span class="label">氏名・社員番号</span><input type="search" name="keyword" value="<?= e($filters['keyword']) ?>" maxlength="50" placeholder="例: 佐藤"></label>
  <div class="filters-actions"><button type="submit" class="button"><?= icon('search') ?>検索</button><a class="button button-ghost" href="/reports/attendance">クリア</a></div>
</form>
<section class="card card-flush">
  <?php if ($rows === []): ?>
    <?= empty_state('該当する社員がいません', '条件を変えて検索してください。') ?>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table table-hover">
        <thead><tr><th>社員番号</th><th>氏名</th><th>部署</th><th class="num">出勤日数</th><th class="num">実働</th><th class="num">残業</th><th class="num">休日労働</th><th class="num">有給</th><th class="num">特別</th><th class="num">欠勤</th><th class="num">打刻漏れ</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): $l = $leaves[(int) $r['id']] ?? []; $alert = (int) $r['overtime_minutes'] >= $alertMinutes; ?>
            <tr class="<?= $alert ? 'is-alert' : '' ?>">
              <td class="nowrap muted"><?= e($r['employee_code']) ?></td>
              <td class="nowrap"><strong><?= e($r['name']) ?></strong></td>
              <td class="nowrap"><?= e($r['department_name'] ?? '') ?></td>
              <td class="num"><?= e($r['days_worked']) ?></td>
              <td class="num"><?= e(hm($r['work_minutes'])) ?></td>
              <td class="num<?= $alert ? ' text-danger strong' : '' ?>"><?= e(hm($r['overtime_minutes'])) ?><?= $alert ? ' <span class="badge badge-danger">超過</span>' : '' ?></td>
              <td class="num"><?= e(hm($r['holiday_work_minutes'])) ?></td>
              <td class="num"><?= e(days($l['paid'] ?? 0)) ?></td>
              <td class="num"><?= e(days($l['special'] ?? 0)) ?></td>
              <td class="num"><?= e(days($l['absence'] ?? 0)) ?></td>
              <td class="num"><?= (int) $r['missing_clock_out'] > 0 ? '<span class="badge badge-danger">' . e($r['missing_clock_out']) . '</span>' : '0' ?></td>
              <td><a class="button button-ghost button-sm" href="/attendance/monthly?user_id=<?= e($r['id']) ?>&amp;month=<?= e($month) ?>">日別</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?= pagination($pager, $query, '/reports/attendance') ?>
