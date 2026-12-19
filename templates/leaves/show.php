<?php
/**
 * @var array<string,mixed> $r @var bool $isOwner @var bool $canCancel @var bool $canDecide @var list<array<string,mixed>> $usages
 */
use_script('/assets/js/approvals.js');
$unit = \App\Domain\LeaveUnit::from($r['unit']);
?>
<div class="page-head">
  <div>
    <div class="breadcrumb"><a href="<?= $isOwner ? '/leaves' : '/reports/leaves' ?>"><?= $isOwner ? '休暇申請・履歴' : '休暇一覧' ?></a> / 申請番号 <?= e($r['id']) ?></div>
    <h1 class="h1"><?= e($r['type_name']) ?> <?= status_badge($r['status']) ?></h1>
  </div>
  <div class="actions">
    <?php if ($canDecide): ?>
      <button type="button" class="button button-primary" data-decide="approve" data-kind="leaves" data-id="<?= e($r['id']) ?>" data-label="<?= e($r['user_name'] . ' さんの ' . $r['type_name']) ?>" data-reload><?= icon('check') ?>承認</button>
      <button type="button" class="button button-danger-ghost" data-decide="reject" data-kind="leaves" data-id="<?= e($r['id']) ?>" data-label="<?= e($r['user_name'] . ' さんの ' . $r['type_name']) ?>" data-reload><?= icon('x') ?>却下</button>
    <?php endif; ?>
    <?php if ($canCancel): ?>
      <form method="post" action="/leaves/<?= e($r['id']) ?>/cancel" class="inline-form"><?= csrf_field() ?>
        <button type="submit" class="button button-danger-ghost" data-confirm="この休暇を取り消しますか？<?= $r['status'] === 'approved' && $r['category'] === 'paid' ? ' 使用した有給休暇の日数は残日数に戻ります。' : '' ?>"><?= icon('trash') ?>申請を取り消す</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<div class="detail-grid">
  <section class="card">
    <dl class="meta-list meta-list-wide">
      <dt>申請者</dt><dd><?= e($r['user_name']) ?> <span class="muted small">(<?= e($r['employee_code']) ?> / <?= e($r['department_name'] ?? '所属なし') ?>)</span></dd>
      <dt>期間</dt><dd><?= e(wdate($r['start_date'])) ?><?= $r['end_date'] !== $r['start_date'] ? ' 〜 ' . e(wdate($r['end_date'])) : '' ?></dd>
      <dt>取得単位</dt><dd><?= e($unit->label()) ?></dd>
      <dt>日数</dt><dd><strong><?= e(days($r['days'])) ?> 日</strong> <span class="muted small">(営業日のみ)</span></dd>
      <dt>理由</dt><dd><?= $r['reason'] !== '' ? nl2br(e($r['reason'])) : '<span class="muted">なし</span>' ?></dd>
      <dt>申請日時</dt><dd><?= e(sdatetime($r['created_at'])) ?></dd>
    </dl>
  </section>
  <aside class="card">
    <h2 class="h3">処理の状況</h2>
    <ol class="timeline">
      <li class="is-done"><strong>申請</strong><span class="muted small"><?= e(sdatetime($r['created_at'])) ?></span></li>
      <?php if ($r['decided_at']): ?>
        <li class="<?= $r['status'] === 'rejected' ? 'is-rejected' : 'is-done' ?>"><strong><?= $r['status'] === 'rejected' ? '却下' : '承認' ?></strong> <?= e($r['approver_name'] ?? '') ?><span class="muted small"><?= e(sdatetime($r['decided_at'])) ?></span><?php if ($r['decision_comment'] !== ''): ?><span class="small">「<?= e($r['decision_comment']) ?>」</span><?php endif; ?></li>
      <?php elseif ($r['status'] === 'pending'): ?>
        <li class="is-waiting"><strong>承認待ち</strong><span class="muted small">部署の承認者または管理者が処理します</span></li>
      <?php endif; ?>
      <?php if ($r['status'] === 'cancelled'): ?>
        <li class="is-cancelled"><strong>取消</strong><span class="muted small"><?= e(sdatetime($r['cancelled_at'])) ?></span></li>
      <?php endif; ?>
    </ol>
    <?php if ($usages !== []): ?>
      <p class="muted small">有給休暇の付与 <?= count($usages) ?> 件から合計 <?= e(days(array_sum(array_map(static fn ($u) => (float) $u['days'], $usages)))) ?> 日を使用しました (有効期限の近い付与から順に使います)。</p>
    <?php endif; ?>
  </aside>
</div>
