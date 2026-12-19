<?php /** @var string $month @var array<int,string> $departments @var ?int $departmentId */
use_script('/assets/js/lib/calendar-grid.js', '/assets/js/calendar.js');
?>
<div class="page-head">
  <div><h1 class="h1">休暇カレンダー</h1><p class="muted"><?= is_admin() ? '全社の' : '自部署の' ?>申請中・承認済みの休暇を表示します。</p></div>
  <div class="actions"><a class="button button-primary" href="/leaves/new"><?= icon('plus') ?>休暇を申請</a></div>
</div>
<section class="card calendar-card" data-calendar data-month="<?= e($month) ?>" data-department="<?= e($departmentId ?? '') ?>">
  <div class="calendar-toolbar">
    <button type="button" class="icon-button" data-cal-prev aria-label="前の月"><?= icon('left') ?></button>
    <h2 class="h2 calendar-title" data-cal-title aria-live="polite"><?= e(jmonth($month)) ?></h2>
    <button type="button" class="icon-button" data-cal-next aria-label="次の月"><?= icon('right') ?></button>
    <button type="button" class="button button-sm" data-cal-today>今月</button>
    <?php if ($departments !== []): ?>
      <label class="field field-inline push-right"><span class="label">部署</span>
        <select data-cal-department>
          <option value="">すべて</option>
          <?php foreach ($departments as $id => $name): ?><option value="<?= e($id) ?>"<?= selected($departmentId, $id) ?>><?= e($name) ?></option><?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>
  </div>
  <div class="calendar-legend small">
    <span class="leave-chip leave-paid">有給休暇</span><span class="leave-chip leave-special">特別休暇</span><span class="leave-chip leave-absence">欠勤</span><span class="leave-chip leave-paid is-pending">申請中</span>
  </div>
  <div class="calendar-body" data-cal-body>
    <div class="chart-loading"><span class="spinner"></span>読み込み中…</div>
  </div>
  <p class="calendar-error alert alert-error" data-cal-error hidden></p>
  <noscript><p class="alert alert-warning">カレンダーの表示には JavaScript が必要です。</p></noscript>
</section>
