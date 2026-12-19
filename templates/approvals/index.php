<?php
/**
 * @var string $tab @var list<array<string,mixed>> $leaves @var list<array<string,mixed>> $corrections
 * @var array<int,array<string,mixed>> $balances @var list<array<string,mixed>> $history
 */
use_script('/assets/js/approvals.js');
?>
<div class="page-head">
  <div><h1 class="h1">承認</h1><p class="muted"><?= is_admin() ? '全社' : '自部署' ?>の申請を承認・却下します。自分の申請は表示されません。</p></div>
</div>
<nav class="tabs" aria-label="承認の種類">
  <a class="tab<?= $tab === 'leaves' ? ' is-active' : '' ?>" href="/approvals?tab=leaves">休暇 <span class="count" data-count="leaves"><?= count($leaves) ?></span></a>
  <a class="tab<?= $tab === 'corrections' ? ' is-active' : '' ?>" href="/approvals?tab=corrections">勤怠修正 <span class="count" data-count="corrections"><?= count($corrections) ?></span></a>
  <a class="tab<?= $tab === 'history' ? ' is-active' : '' ?>" href="/approvals?tab=history">処理済み</a>
</nav>

<?php if ($tab === 'leaves'): ?>
  <section class="card card-flush">
    <?php if ($leaves === []): ?>
      <?= empty_state('承認待ちの休暇申請はありません') ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table approval-table">
          <thead><tr><th>申請者</th><th>種類</th><th>期間</th><th class="num">日数</th><th>理由</th><th>申請日時</th><th class="actions-col">操作</th></tr></thead>
          <tbody>
            <?php foreach ($leaves as $l): $b = $balances[(int) $l['user_id']] ?? null; ?>
              <tr data-row="leaves-<?= e($l['id']) ?>">
                <td class="nowrap"><strong><?= e($l['user_name']) ?></strong><br><span class="small muted"><?= e($l['department_name'] ?? '') ?></span></td>
                <td class="nowrap"><?= e($l['type_name']) ?><?= $l['unit'] !== 'full' ? '<br><span class="badge badge-info">' . e(\App\Domain\LeaveUnit::from($l['unit'])->label()) . '</span>' : '' ?></td>
                <td class="nowrap"><a href="/leaves/<?= e($l['id']) ?>"><?= e(wdate($l['start_date'])) ?><?= $l['end_date'] !== $l['start_date'] ? '<br>〜 ' . e(wdate($l['end_date'])) : '' ?></a></td>
                <td class="num"><?= e(days($l['days'])) ?> 日<?php if ($b !== null): ?><br><span class="small muted">残 <?= e(days($b['remaining'])) ?> 日</span><?php endif; ?></td>
                <td class="cell-text small"><?= $l['reason'] !== '' ? e($l['reason']) : '<span class="muted">なし</span>' ?></td>
                <td class="nowrap small muted"><?= e(sdatetime($l['created_at'])) ?></td>
                <td class="actions-col">
                  <div class="actions">
                    <button type="button" class="button button-primary button-sm" data-decide="approve" data-kind="leaves" data-id="<?= e($l['id']) ?>" data-label="<?= e($l['user_name'] . ' さんの ' . $l['type_name'] . ' (' . wdate($l['start_date'], false) . ')') ?>">承認</button>
                    <button type="button" class="button button-danger-ghost button-sm" data-decide="reject" data-kind="leaves" data-id="<?= e($l['id']) ?>" data-label="<?= e($l['user_name'] . ' さんの ' . $l['type_name'] . ' (' . wdate($l['start_date'], false) . ')') ?>">却下</button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php elseif ($tab === 'corrections'): ?>
  <section class="card card-flush">
    <?php if ($corrections === []): ?>
      <?= empty_state('承認待ちの勤怠修正はありません') ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table approval-table">
          <thead><tr><th>申請者</th><th>勤務日</th><th>修正前</th><th>修正後</th><th>理由</th><th>申請日時</th><th class="actions-col">操作</th></tr></thead>
          <tbody>
            <?php foreach ($corrections as $c): ?>
              <tr data-row="corrections-<?= e($c['id']) ?>">
                <td class="nowrap"><strong><?= e($c['user_name']) ?></strong><br><span class="small muted"><?= e($c['department_name'] ?? '') ?></span></td>
                <td class="nowrap"><?= e(wdate($c['work_date'])) ?></td>
                <td class="nowrap small muted"><?= $c['before_clock_in'] ? e(clock($c['before_clock_in'], $c['work_date'])) . '〜' . e(clock($c['before_clock_out'], $c['work_date']) ?: '未打刻') . '<br>休憩 ' . e($c['before_break_minutes']) . ' 分' : '記録なし' ?></td>
                <td class="nowrap"><strong><?= e(clock($c['clock_in'], $c['work_date'])) ?>〜<?= e(clock($c['clock_out'], $c['work_date'])) ?></strong><br><span class="small">休憩 <?= e($c['break_minutes']) ?> 分</span></td>
                <td class="cell-text small"><?= e($c['reason']) ?></td>
                <td class="nowrap small muted"><?= e(sdatetime($c['created_at'])) ?></td>
                <td class="actions-col">
                  <div class="actions">
                    <button type="button" class="button button-primary button-sm" data-decide="approve" data-kind="corrections" data-id="<?= e($c['id']) ?>" data-label="<?= e($c['user_name'] . ' さんの ' . wdate($c['work_date'], false) . ' の勤怠修正') ?>">承認</button>
                    <button type="button" class="button button-danger-ghost button-sm" data-decide="reject" data-kind="corrections" data-id="<?= e($c['id']) ?>" data-label="<?= e($c['user_name'] . ' さんの ' . wdate($c['work_date'], false) . ' の勤怠修正') ?>">却下</button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php else: ?>
  <section class="card card-flush">
    <?php if ($history === []): ?>
      <?= empty_state('処理済みの申請はまだありません') ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table table-compact">
          <thead><tr><th>処理日時</th><th>申請者</th><th>内容</th><th>結果</th><th>承認者</th><th>コメント</th></tr></thead>
          <tbody>
            <?php foreach ($history as $h): ?>
              <tr>
                <td class="nowrap small"><?= e(sdatetime($h['decided_at'])) ?></td>
                <td class="nowrap"><?= e($h['user_name']) ?></td>
                <td class="small"><?php if ($h['kind'] === 'leave'): ?><a href="/leaves/<?= e($h['id']) ?>"><?= e($h['type_name']) ?> <?= e(wdate($h['start_date'], false)) ?><?= $h['end_date'] !== $h['start_date'] ? '〜' . e(wdate($h['end_date'], false)) : '' ?></a><?php else: ?>勤怠修正 <?= e(wdate($h['work_date'], false)) ?><?php endif; ?></td>
                <td><?= status_badge($h['status']) ?></td>
                <td class="nowrap small"><?= e($h['approver_name'] ?? '') ?></td>
                <td class="small muted"><?= e($h['decision_comment']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>
