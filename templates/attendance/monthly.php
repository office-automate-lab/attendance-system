<?php
/**
 * @var array<string,mixed> $target @var bool $isSelf @var array<string,mixed> $report @var string $month
 * @var string $prev @var string $next @var int $alertMinutes
 */
$t = $report['totals'];
$q = $isSelf ? [] : ['user_id' => $target['id']];
?>
<div class="page-head">
  <div>
    <?php if (!$isSelf): ?><div class="breadcrumb"><a href="/reports/attendance?month=<?= e($month) ?>">勤怠一覧</a> / <?= e($target['name']) ?></div><?php endif; ?>
    <h1 class="h1">月別勤務実績 <span class="muted h1-sub"><?= e($target['name']) ?> (<?= e($target['employee_code']) ?>)</span></h1>
  </div>
  <div class="actions">
    <nav class="month-nav" aria-label="月の切り替え">
      <a class="icon-button" href="/attendance/monthly<?= e(query_string(['month' => $prev] + $q)) ?>" aria-label="前の月"><?= icon('left') ?></a>
      <form method="get" action="/attendance/monthly" class="month-form">
        <?php if (!$isSelf): ?><input type="hidden" name="user_id" value="<?= e($target['id']) ?>"><?php endif; ?>
        <input type="month" name="month" value="<?= e($month) ?>" aria-label="表示する月" data-autosubmit>
      </form>
      <a class="icon-button" href="/attendance/monthly<?= e(query_string(['month' => $next] + $q)) ?>" aria-label="次の月"><?= icon('right') ?></a>
    </nav>
    <a class="button" href="/attendance/monthly/export<?= e(query_string(['month' => $month] + $q)) ?>"><?= icon('download') ?>CSV</a>
  </div>
</div>

<div class="kpi-grid kpi-grid-6">
  <div class="card kpi"><span class="kpi-label">出勤日数</span><span class="kpi-value"><?= e($t['days_worked']) ?><small> / <?= e($t['scheduled_days']) ?> 日</small></span><span class="kpi-sub">分母は所定の営業日</span></div>
  <div class="card kpi"><span class="kpi-label">実働時間</span><span class="kpi-value"><?= e(hm($t['work_minutes'])) ?></span></div>
  <div class="card kpi<?= $t['overtime_minutes'] >= $alertMinutes ? ' kpi-alert' : '' ?>"><span class="kpi-label">残業時間</span><span class="kpi-value"><?= e(hm($t['overtime_minutes'])) ?></span><span class="kpi-sub">警告ライン <?= e(hm($alertMinutes)) ?></span></div>
  <div class="card kpi"><span class="kpi-label">休日労働</span><span class="kpi-value"><?= e(hm($t['holiday_work_minutes'])) ?></span></div>
  <div class="card kpi"><span class="kpi-label">休暇</span><span class="kpi-value"><?= e(days($t['paid_days'] + $t['special_days'])) ?><small> 日</small></span><span class="kpi-sub">有給 <?= e(days($t['paid_days'])) ?> / 特別 <?= e(days($t['special_days'])) ?></span></div>
  <div class="card kpi<?= $t['absence_days'] + $t['missing'] > 0 ? ' kpi-attention' : '' ?>"><span class="kpi-label">欠勤 / 打刻漏れ</span><span class="kpi-value"><?= e(days($t['absence_days'])) ?><small> 日</small> / <?= e($t['missing']) ?><small> 件</small></span></div>
</div>

<section class="card card-flush">
  <div class="table-wrap">
    <table class="table table-compact monthly-table">
      <thead>
        <tr><th>日付</th><th>区分</th><th class="num">出勤</th><th class="num">退勤</th><th class="num">休憩</th><th class="num">実働</th><th class="num">残業</th><th class="num">休日労働</th><th>休暇・備考</th><?php if ($isSelf): ?><th></th><?php endif; ?></tr>
      </thead>
      <tbody>
        <?php foreach ($report['days'] as $d): $r = $d['record']; $done = $r !== null && $r['clock_out'] !== null; ?>
          <tr class="<?= $d['is_holiday'] ? 'is-holiday' : '' ?><?= $d['dow'] === 0 ? ' is-sunday' : ($d['dow'] === 6 ? ' is-saturday' : '') ?><?= $d['is_today'] ? ' is-today' : '' ?>">
            <td class="nowrap"><?= e(wdate($d['date'], false)) ?></td>
            <td class="nowrap small"><?= $d['is_holiday'] ? e($d['holiday_name'] ?? '休日') : '<span class="muted">平日</span>' ?></td>
            <td class="num"><?= e(clock($r['clock_in'] ?? null, $d['date'])) ?></td>
            <td class="num"><?= e(clock($r['clock_out'] ?? null, $d['date'])) ?></td>
            <td class="num"><?= $done ? e(hm($r['applied_break_minutes'])) : '' ?></td>
            <td class="num"><?= $done ? e(hm($r['work_minutes'])) : '' ?></td>
            <td class="num<?= $done && $r['overtime_minutes'] > 0 ? ' strong' : '' ?>"><?= $done && $r['overtime_minutes'] > 0 ? e(hm($r['overtime_minutes'])) : '' ?></td>
            <td class="num"><?= $done && $r['holiday_work_minutes'] > 0 ? e(hm($r['holiday_work_minutes'])) : '' ?></td>
            <td class="small">
              <?php foreach ($d['leaves'] as $l): ?>
                <span class="leave-chip leave-<?= e($l['category']) ?><?= $l['status'] === 'pending' ? ' is-pending' : '' ?>"><?= e($l['type_name']) ?><?= $l['unit'] !== 'full' ? ' (' . e($l['unit_label']) . ')' : '' ?><?= $l['status'] === 'pending' ? ' 申請中' : '' ?></span>
              <?php endforeach; ?>
              <?php if ($d['missing_clock_out']): ?><span class="badge badge-danger">退勤打刻なし</span><?php endif; ?>
              <?php if ($d['correction_pending']): ?><span class="badge badge-warning">修正申請中</span><?php endif; ?>
              <?php if ($r !== null && $r['source'] === 'correction'): ?><span class="badge badge-neutral">修正済み</span><?php endif; ?>
              <?php if ($r !== null && $done && (int) $r['applied_break_minutes'] !== (int) $r['break_minutes']): ?><span class="muted" title="休憩の記録がないため、設定に従って自動で差し引きました">休憩自動控除</span><?php endif; ?>
            </td>
            <?php if ($isSelf): ?>
              <td class="nowrap"><?php if (!$d['is_future'] && !$d['correction_pending']): ?><a class="button button-ghost button-sm" href="/corrections/new?date=<?= e($d['date']) ?>">修正</a><?php endif; ?></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr><th colspan="2">合計</th><th colspan="2" class="num">出勤 <?= e($t['days_worked']) ?> 日</th><th></th><th class="num"><?= e(hm($t['work_minutes'])) ?></th><th class="num"><?= e(hm($t['overtime_minutes'])) ?></th><th class="num"><?= e(hm($t['holiday_work_minutes'])) ?></th><th colspan="<?= $isSelf ? 2 : 1 ?>" class="small">有給 <?= e(days($t['paid_days'])) ?> 日 / 特別休暇 <?= e(days($t['special_days'])) ?> 日 / 欠勤 <?= e(days($t['absence_days'])) ?> 日</th></tr>
      </tfoot>
    </table>
  </div>
</section>
<p class="muted small">実働 = 退勤 − 出勤 − 休憩 (1 分単位)。残業は平日の所定労働時間を超えた分、休日 (定休日・祝日・会社休日) の勤務は休日労働として集計します。本システムの集計は法令上の判定を保証するものではありません。</p>
