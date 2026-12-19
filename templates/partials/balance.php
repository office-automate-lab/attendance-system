<?php /** 有給休暇の残日数カード @var array<string,mixed> $balance */ ?>
<div class="balance">
  <div class="balance-main"><span class="balance-value"><?= e(days($balance['remaining'])) ?></span><span class="balance-unit">日</span></div>
  <dl class="balance-list">
    <div><dt>申請中 (予約)</dt><dd><?= e(days($balance['pending'])) ?> 日</dd></div>
    <div><dt>申請できる日数</dt><dd><strong><?= e(days($balance['available'])) ?> 日</strong></dd></div>
    <div><dt>90 日以内に失効</dt><dd class="<?= $balance['expiring'] > 0 ? 'text-warning' : '' ?>"><?= e(days($balance['expiring'])) ?> 日</dd></div>
    <?php if ($balance['next_expiry']): ?><div><dt>次の失効日</dt><dd><?= e(wdate($balance['next_expiry'])) ?></dd></div><?php endif; ?>
  </dl>
</div>
