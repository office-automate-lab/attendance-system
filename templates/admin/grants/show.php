<?php /** @var array<string,mixed> $target @var array<string,mixed> $balance @var list<array<string,mixed>> $taken @var string $today */
$balance['grants'] = array_reverse($balance['grants']);
?>
<div class="page-head">
  <div><div class="breadcrumb"><a href="/admin/leave-grants">有給休暇の付与</a> / <?= e($target['name']) ?></div>
    <h1 class="h1">有給休暇の付与履歴 <span class="muted h1-sub"><?= e($target['name']) ?> (<?= e($target['employee_code']) ?>)</span></h1>
    <p class="muted">入社日 <?= e(wdate($target['hire_date'])) ?> / <?= e($target['department_name'] ?? '未所属') ?></p></div>
</div>
<div class="detail-grid detail-grid-left">
  <aside class="card"><h2 class="h3">残日数</h2><?php require dirname(__DIR__, 2) . '/partials/balance.php'; ?></aside>
  <div>
    <section class="card card-flush">
      <div class="card-head pad"><h2 class="h3">付与</h2></div>
      <?php if ($balance['grants'] === []): ?>
        <?= empty_state('付与の記録がありません', '「有給休暇の付与」画面から一括付与または個別付与をしてください。') ?>
      <?php else: ?>
        <div class="table-wrap"><table class="table table-compact">
          <thead><tr><th>付与日</th><th>有効期限</th><th>区分</th><th class="num">付与</th><th class="num">使用</th><th class="num">残り</th><th>メモ</th><th>状態</th></tr></thead>
          <tbody>
            <?php foreach ($balance['grants'] as $g): $expired = $g['expires_on'] < $today; $future = $g['grant_date'] > $today; ?>
              <tr class="<?= $expired ? 'is-muted' : '' ?>">
                <td class="nowrap"><?= e(wdate($g['grant_date'])) ?></td>
                <td class="nowrap"><?= e(wdate($g['expires_on'])) ?></td>
                <td><?= $g['kind'] === 'auto' ? badge('ルール', 'info') : badge('個別', 'neutral') ?></td>
                <td class="num"><?= e(days($g['days'])) ?></td>
                <td class="num"><?= e(days($g['used_days'])) ?></td>
                <td class="num strong"><?= e(days((float) $g['days'] - (float) $g['used_days'])) ?></td>
                <td class="small"><?= e($g['note']) ?><?= $g['created_by_name'] ? '<br><span class="muted">' . e($g['created_by_name']) . '</span>' : '' ?></td>
                <td><?= $expired ? badge('失効', 'neutral') : ($future ? badge('付与前', 'warning') : badge('有効', 'success')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </section>
    <section class="card card-flush">
      <div class="card-head pad"><h2 class="h3">取得 (承認済み)</h2></div>
      <?php $paid = array_values(array_filter($taken, static fn ($t) => $t['category'] === 'paid')); ?>
      <?php if ($paid === []): ?>
        <?= empty_state('有給休暇の取得はありません') ?>
      <?php else: ?>
        <div class="table-wrap"><table class="table table-compact">
          <thead><tr><th>期間</th><th>単位</th><th class="num">日数</th><th>承認者</th></tr></thead>
          <tbody><?php foreach ($paid as $t): ?>
            <tr><td class="nowrap"><a href="/leaves/<?= e($t['id']) ?>"><?= e(wdate($t['start_date'])) ?><?= $t['end_date'] !== $t['start_date'] ? '〜' . e(wdate($t['end_date'], false)) : '' ?></a></td>
              <td><?= e(\App\Domain\LeaveUnit::from($t['unit'])->label()) ?></td><td class="num"><?= e(days($t['days'])) ?></td><td class="small"><?= e($t['approver_name'] ?? '') ?></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
    </section>
  </div>
</div>
