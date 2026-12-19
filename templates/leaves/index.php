<?php
/**
 * @var list<array<string,mixed>> $rows @var \App\Core\Paginator $pager @var array<string,mixed> $filters
 * @var list<array<string,mixed>> $types @var array<string,mixed> $balance @var string $today
 */
?>
<div class="page-head">
  <div><h1 class="h1">休暇申請・履歴</h1><p class="muted">有給休暇・半休・特別休暇・欠勤を申請できます。</p></div>
  <div class="actions"><a class="button" href="/leaves/calendar"><?= icon('calendar') ?>休暇カレンダー</a><a class="button button-primary" href="/leaves/new"><?= icon('plus') ?>休暇を申請</a></div>
</div>
<div class="detail-grid detail-grid-left">
  <aside class="card">
    <h2 class="h3">有給休暇の残日数</h2>
    <?php require dirname(__DIR__) . '/partials/balance.php'; ?>
    <p class="muted small">申請中の有給は残日数から予約され、承認されると使用済みになります。付与の履歴は管理者に確認してください。</p>
  </aside>
  <div>
    <form method="get" action="/leaves" class="card filters filters-compact" role="search">
      <label class="field"><span class="label">状態</span>
        <select name="status"><option value="">すべて</option><?php foreach (\App\Domain\RequestStatus::options() as $k => $label): ?><option value="<?= e($k) ?>"<?= selected($filters['status'], $k) ?>><?= e($label) ?></option><?php endforeach; ?></select>
      </label>
      <label class="field"><span class="label">種類</span>
        <select name="leave_type_id"><option value="">すべて</option><?php foreach ($types as $t): ?><option value="<?= e($t['id']) ?>"<?= selected($filters['leave_type_id'], $t['id']) ?>><?= e($t['name']) ?></option><?php endforeach; ?></select>
      </label>
      <label class="field"><span class="label">年</span>
        <select name="year"><option value="">すべて</option><?php for ($y = (int) substr($today, 0, 4) + 1; $y >= (int) substr($today, 0, 4) - 3; $y--): ?><option value="<?= e($y) ?>"<?= selected($filters['year'], $y) ?>><?= e($y) ?>年</option><?php endfor; ?></select>
      </label>
      <div class="filters-actions"><button type="submit" class="button"><?= icon('search') ?>絞り込み</button><a class="button button-ghost" href="/leaves">クリア</a></div>
    </form>
    <section class="card card-flush">
      <?php if ($rows === []): ?>
        <?= empty_state('該当する休暇申請はありません', '条件を変えるか、新しく申請してください。', '<a class="button" href="/leaves/new">休暇を申請</a>') ?>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table table-hover">
            <thead><tr><th>期間</th><th>種類</th><th class="num">日数</th><th>状態</th><th>申請日</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($rows as $r): ?>
                <tr>
                  <td class="nowrap"><a href="/leaves/<?= e($r['id']) ?>"><?= e(wdate($r['start_date'])) ?><?= $r['end_date'] !== $r['start_date'] ? '〜' . e(wdate($r['end_date'], false)) : '' ?></a></td>
                  <td class="nowrap"><?= e($r['type_name']) ?><?= $r['unit'] !== 'full' ? ' <span class="badge badge-info">' . e(\App\Domain\LeaveUnit::from($r['unit'])->label()) . '</span>' : '' ?></td>
                  <td class="num"><?= e(days($r['days'])) ?> 日</td>
                  <td><?= status_badge($r['status']) ?></td>
                  <td class="nowrap small muted"><?= e(sdatetime($r['created_at'])) ?></td>
                  <td><a class="button button-ghost button-sm" href="/leaves/<?= e($r['id']) ?>">詳細</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
    <?= pagination($pager, $filters, '/leaves') ?>
  </div>
</div>
