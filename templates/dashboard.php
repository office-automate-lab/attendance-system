<?php
/**
 * @var array<string,mixed> $state @var array<string,mixed> $today @var ?array<string,int> $approvals
 * @var array<string,int> $mine @var array<string,mixed> $balance @var list<array<string,mixed>> $announcements @var int $year
 */
use_script('/assets/vendor/chart.js/chart.umd.min.js', '/assets/js/lib/time-format.js', '/assets/js/punch.js', '/assets/js/dashboard.js');
$statusLabels = ['working' => '勤務中', 'on_break' => '休憩中', 'finished' => '退勤済み', 'leave' => '休暇', 'not_started' => '未出勤'];
$c = $today['counts'];
?>
<div class="page-head">
  <div>
    <h1 class="h1">ダッシュボード</h1>
    <p class="muted"><?= e(wdate($today['date'])) ?><?= $today['is_holiday'] ? ' ・ ' . e($today['holiday_name'] ?? '定休日') : '' ?></p>
  </div>
</div>

<div class="dashboard-top">
  <?php require __DIR__ . '/partials/punch-card.php'; ?>

  <div class="kpi-grid kpi-grid-2x2">
    <?php if ($approvals !== null): ?>
      <a class="card kpi<?= $approvals['leaves'] + $approvals['corrections'] > 0 ? ' kpi-attention' : '' ?>" href="/approvals">
        <span class="kpi-label"><?= icon('check') ?>承認待ち</span>
        <span class="kpi-value"><?= e($approvals['leaves'] + $approvals['corrections']) ?><small> 件</small></span>
        <span class="kpi-sub">休暇 <?= e($approvals['leaves']) ?> 件 / 勤怠修正 <?= e($approvals['corrections']) ?> 件</span>
      </a>
    <?php else: ?>
      <a class="card kpi" href="/leaves?status=pending">
        <span class="kpi-label"><?= icon('inbox') ?>申請中</span>
        <span class="kpi-value"><?= e($mine['leaves'] + $mine['corrections']) ?><small> 件</small></span>
        <span class="kpi-sub">休暇 <?= e($mine['leaves']) ?> 件 / 勤怠修正 <?= e($mine['corrections']) ?> 件</span>
      </a>
    <?php endif; ?>
    <a class="card kpi" href="/leaves">
      <span class="kpi-label"><?= icon('plane') ?>有給休暇の残日数</span>
      <span class="kpi-value"><?= e(days($balance['remaining'])) ?><small> 日</small></span>
      <span class="kpi-sub">
        <?php if ($balance['pending'] > 0): ?>申請中 <?= e(days($balance['pending'])) ?> 日 / <?php endif; ?>
        <?php if ($balance['expiring'] > 0): ?><span class="text-warning">90 日以内に <?= e(days($balance['expiring'])) ?> 日が失効</span><?php else: ?>近く失効する日数はありません<?php endif; ?>
      </span>
    </a>
    <div class="card kpi kpi-span">
      <span class="kpi-label"><?= icon('users') ?>本日の出勤状況 <small class="muted">(<?= e($today['scope_label']) ?>)</small></span>
      <div class="status-counts">
        <?php foreach (['working', 'on_break', 'finished', 'leave', 'not_started'] as $k): ?>
          <div class="status-count status-count-<?= e($k) ?>"><span class="status-count-value"><?= e($c[$k]) ?></span><span class="status-count-label"><?= e($statusLabels[$k]) ?></span></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<div class="grid-2">
  <section class="card" aria-labelledby="overtime-title">
    <div class="card-head"><h2 class="h3" id="overtime-title">月別残業時間</h2><a class="small" href="/attendance/monthly">勤務実績を見る</a></div>
    <div class="chart-box" data-chart="overtime" data-src="/api/dashboard/overtime">
      <div class="chart-loading" data-chart-loading><span class="spinner"></span>読み込み中…</div>
      <canvas aria-label="直近 6 か月の残業時間のグラフ" role="img"></canvas>
    </div>
    <p class="muted small" data-chart-note></p>
  </section>
  <section class="card" aria-labelledby="dept-title">
    <div class="card-head"><h2 class="h3" id="dept-title">部署別の休暇取得状況 (<?= e($year) ?>年)</h2><a class="small" href="/leaves/calendar">カレンダー</a></div>
    <div class="chart-box" data-chart="department-leaves" data-src="/api/dashboard/department-leaves?year=<?= e($year) ?>">
      <div class="chart-loading" data-chart-loading><span class="spinner"></span>読み込み中…</div>
      <canvas aria-label="部署別の休暇取得日数のグラフ" role="img"></canvas>
    </div>
    <p class="muted small">承認済みの休暇の日数 (開始日が <?= e($year) ?> 年のもの)。</p>
  </section>
</div>

<div class="grid-2">
  <section class="card" aria-labelledby="news-title">
    <div class="card-head"><h2 class="h3" id="news-title">お知らせ</h2><?php if (is_admin()): ?><a class="small" href="/admin/announcements">管理</a><?php endif; ?></div>
    <?php if ($announcements === []): ?>
      <?= empty_state('掲載中のお知らせはありません') ?>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($announcements as $a): ?>
          <li>
            <details>
              <summary><?php if ((int) $a['is_important']): ?><span class="badge badge-danger">重要</span> <?php endif; ?><span class="news-title"><?= e($a['title']) ?></span><span class="muted small"><?= e(wdate($a['publish_from'], false)) ?></span></summary>
              <div class="news-body"><?= nl2br(e($a['body'])) ?></div>
            </details>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="card card-flush" aria-labelledby="members-title">
    <div class="card-head pad"><h2 class="h3" id="members-title">本日のメンバー (<?= e($today['scope_label']) ?>)</h2></div>
    <?php if (!can_approve()): ?>
      <p class="muted small pad-x">出勤状況の内訳は承認者・管理者に表示されます。</p>
    <?php elseif ($today['members'] === []): ?>
      <?= empty_state('対象の社員がいません') ?>
    <?php else: ?>
      <div class="table-wrap scroll-y">
        <table class="table table-compact">
          <thead><tr><th>氏名</th><?php if (is_admin()): ?><th>部署</th><?php endif; ?><th>状況</th><th>出勤</th><th>退勤</th></tr></thead>
          <tbody>
            <?php foreach ($today['members'] as $m): ?>
              <tr>
                <td class="nowrap"><?= e($m['name']) ?></td>
                <?php if (is_admin()): ?><td class="nowrap muted"><?= e($m['department_name'] ?? '') ?></td><?php endif; ?>
                <td><span class="status-pill status-<?= e($m['status']) ?>"><?= e($statusLabels[$m['status']]) ?></span><?php if ($m['leave']): ?> <span class="small muted"><?= e($m['leave']) ?></span><?php endif; ?></td>
                <td class="num"><?= e(clock($m['clock_in'], $today['date'])) ?></td>
                <td class="num"><?= e(clock($m['clock_out'], $today['date'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
