<?php
/** 打刻カード (ダッシュボード・打刻画面) @var array<string,mixed> $state */
use App\Service\AttendanceService;

$icons = ['clock_in' => 'login', 'break_start' => 'coffee', 'break_end' => 'play', 'clock_out' => 'logout'];
?>
<section class="card punch-card" data-punch-card aria-labelledby="punch-title">
  <div class="punch-head">
    <div>
      <h2 class="h3" id="punch-title">本日の打刻</h2>
      <div class="punch-date" data-punch-date><?= e(wdate($state['work_date'])) ?></div>
    </div>
    <span class="status-pill status-<?= e($state['status']) ?>" data-punch-status><?= e($state['status_label']) ?></span>
  </div>
  <?php $serverNow = \App\Core\Clock::now(); ?>
  <div class="punch-clock" data-clock data-server-epoch="<?= e($serverNow->format('U')) ?>" data-server-utc-offset="<?= e($serverNow->format('Z')) ?>" aria-live="off"><?= e(date('H:i', (int) strtotime($state['server_time']))) ?></div>
  <dl class="punch-times">
    <div><dt>出勤</dt><dd data-punch-in><?= e(clock($state['clock_in'], $state['work_date']) ?: '--:--') ?></dd></div>
    <div><dt>休憩</dt><dd data-punch-break><?= e(hm($state['break_minutes'])) ?><?= $state['on_break_since'] ? '<small> (' . e(clock($state['on_break_since'])) . '〜)</small>' : '' ?></dd></div>
    <div><dt>退勤</dt><dd data-punch-out><?= e(clock($state['clock_out'], $state['work_date']) ?: '--:--') ?></dd></div>
    <div><dt>実働</dt><dd data-punch-work><?= e($state['work_label'] ?? '--:--') ?></dd></div>
  </dl>
  <div class="punch-actions">
    <?php foreach (AttendanceService::PUNCHES as $type => $label): ?>
      <button type="button" class="punch-button punch-<?= e($type) ?>" data-punch="<?= e($type) ?>"<?= in_array($type, $state['actions'], true) ? '' : ' disabled' ?>>
        <?= icon($icons[$type]) ?><span><?= e($label) ?></span>
      </button>
    <?php endforeach; ?>
  </div>
  <div class="alert alert-warning punch-warning" data-punch-missing<?= $state['missing_clock_out_date'] === null ? ' hidden' : '' ?>>
    <span data-punch-missing-text><?= $state['missing_clock_out_date'] !== null ? e(wdate($state['missing_clock_out_date'])) . ' の退勤が打刻されていません。' : '' ?></span>
    <a href="/corrections/new?date=<?= e($state['missing_clock_out_date'] ?? '') ?>" data-punch-missing-link>修正を申請する</a>
  </div>
</section>
