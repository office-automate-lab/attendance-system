<?php
/** @var array<string,mixed> $state @var array<string,array<string,mixed>> $recent @var string $workStart @var string $workEnd */
use_script('/assets/js/lib/time-format.js', '/assets/js/punch.js');
?>
<div class="page-head">
  <div><h1 class="h1">打刻</h1><p class="muted">所定の勤務時間: <?= e($workStart) ?>〜<?= e($workEnd) ?>。押し忘れ・押し間違いは勤怠修正で申請してください。</p></div>
  <div class="actions"><a class="button" href="/attendance/monthly"><?= icon('list') ?>月別勤務実績</a><a class="button" href="/corrections/new"><?= icon('edit') ?>勤怠修正を申請</a></div>
</div>
<div class="punch-layout">
  <?php require dirname(__DIR__) . '/partials/punch-card.php'; ?>
  <section class="card card-flush" aria-labelledby="recent-title">
    <div class="card-head pad"><h2 class="h3" id="recent-title">直近 7 日間</h2></div>
    <?php if ($recent === []): ?>
      <?= empty_state('まだ勤怠の記録がありません', '「出勤」ボタンを押すと記録が始まります。') ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table table-compact">
          <thead><tr><th>日付</th><th class="num">出勤</th><th class="num">退勤</th><th class="num">休憩</th><th class="num">実働</th><th class="num">残業</th></tr></thead>
          <tbody>
            <?php foreach ($recent as $date => $r): ?>
              <tr>
                <td class="nowrap"><?= e(wdate($date, false)) ?></td>
                <td class="num"><?= e(clock($r['clock_in'], $date)) ?></td>
                <td class="num"><?= $r['clock_out'] ? e(clock($r['clock_out'], $date)) : '<span class="muted">-</span>' ?></td>
                <td class="num"><?= $r['clock_out'] ? e(hm($r['applied_break_minutes'])) : e(hm($r['break_minutes'])) ?></td>
                <td class="num"><?= $r['clock_out'] ? e(hm($r['work_minutes'])) : '' ?></td>
                <td class="num"><?= $r['clock_out'] && $r['overtime_minutes'] > 0 ? e(hm($r['overtime_minutes'])) : '' ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
