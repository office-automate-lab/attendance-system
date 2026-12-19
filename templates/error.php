<?php /** @var int $status @var string $message */ ?>
<div class="card error-card">
  <div class="error-code"><?= e($status) ?></div>
  <h1 class="h2"><?= e($message) ?></h1>
  <p class="muted"><?= $status === 403 ? '権限が必要な場合は、システム管理者に依頼してください。' : 'URL が正しいか確認してください。' ?></p>
  <p><a class="button" href="/">ダッシュボードへ戻る</a></p>
</div>
