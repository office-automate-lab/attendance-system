<?php /** トースト・確認ダイアログ・読み込み表示 (すべてのページ共通) @var list<array{type:string,message:string}> $flashes */ ?>
<div class="toast-region" id="toast-region" aria-live="polite" aria-atomic="false">
  <?php foreach ($flashes ?? [] as $f): ?>
    <div class="toast toast-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>" data-toast>
      <span class="toast-message"><?= e($f['message']) ?></span>
      <button type="button" class="toast-close" data-toast-close aria-label="閉じる">×</button>
    </div>
  <?php endforeach; ?>
</div>
<dialog class="dialog" id="confirm-dialog" aria-labelledby="confirm-title">
  <form method="dialog" class="dialog-body">
    <h2 class="dialog-title" id="confirm-title">確認</h2>
    <p class="dialog-message" data-dialog-message></p>
    <label class="field dialog-input" data-dialog-input hidden>
      <span class="label" data-dialog-input-label>コメント</span>
      <textarea rows="3" maxlength="500" data-dialog-textarea></textarea>
      <span class="field-error" data-dialog-error hidden></span>
    </label>
    <div class="dialog-actions">
      <button type="submit" value="cancel" class="button" data-dialog-cancel>キャンセル</button>
      <button type="submit" value="ok" class="button button-primary" data-dialog-ok>OK</button>
    </div>
  </form>
</dialog>
<div class="page-loading" id="page-loading" hidden><span class="spinner" aria-hidden="true"></span><span class="visually-hidden">読み込み中</span></div>
