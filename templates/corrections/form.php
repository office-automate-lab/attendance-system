<?php /** @var array<string,mixed> $values @var array<string,string> $errors @var ?array<string,mixed> $current @var string $today */ ?>
<div class="page-head">
  <div><div class="breadcrumb"><a href="/corrections">勤怠修正申請</a> / 新規</div><h1 class="h1">勤怠修正の申請</h1></div>
</div>
<div class="detail-grid">
  <div class="card">
    <?php if ($errors !== []): ?><div class="alert alert-error" role="alert" tabindex="-1" data-autofocus>入力内容を確認してください。</div><?php endif; ?>
    <form method="post" action="/corrections" class="form-grid" data-loading novalidate>
      <?= csrf_field() ?>
      <label class="field">
        <span class="label">勤務日<span class="req">必須</span></span>
        <input type="date" name="work_date" value="<?= e($values['work_date'] ?? '') ?>" max="<?= e($today) ?>" required<?= invalid($errors, 'work_date') ?> data-correction-date>
        <?= field_error($errors, 'work_date') ?>
      </label>
      <label class="field">
        <span class="label">休憩時間 (分)<span class="req">必須</span></span>
        <input type="number" name="break_minutes" value="<?= e($values['break_minutes'] ?? '60') ?>" min="0" max="720" step="1" inputmode="numeric" required<?= invalid($errors, 'break_minutes') ?>>
        <?= field_error($errors, 'break_minutes') ?>
      </label>
      <label class="field">
        <span class="label">出勤時刻<span class="req">必須</span></span>
        <input type="time" name="clock_in" value="<?= e($values['clock_in'] ?? '') ?>" required<?= invalid($errors, 'clock_in') ?>>
        <?= field_error($errors, 'clock_in') ?>
      </label>
      <div class="field">
        <label class="label" for="clock_out">退勤時刻<span class="req">必須</span></label>
        <input type="time" id="clock_out" name="clock_out" value="<?= e($values['clock_out'] ?? '') ?>" required<?= invalid($errors, 'clock_out') ?>>
        <label class="checkbox small"><input type="checkbox" name="clock_out_next_day" value="1"<?= checked(!empty($values['clock_out_next_day'])) ?>>翌日 (日付をまたいで退勤)</label>
        <?= field_error($errors, 'clock_out') ?>
      </div>
      <label class="field span-2">
        <span class="label">修正の理由<span class="req">必須</span></span>
        <textarea name="reason" rows="3" maxlength="500" required placeholder="例: 外出先から直帰したため退勤を打刻できなかった"<?= invalid($errors, 'reason') ?>><?= e($values['reason'] ?? '') ?></textarea>
        <?= field_error($errors, 'reason') ?>
      </label>
      <div class="form-actions span-2"><a class="button" href="/corrections">キャンセル</a><button type="submit" class="button button-primary">申請する</button></div>
    </form>
  </div>
  <aside class="card">
    <h2 class="h3">この日の現在の記録</h2>
    <?php if ($current === null || $current['clock_in'] === null): ?>
      <p class="muted">打刻の記録はありません。</p>
    <?php else: ?>
      <dl class="meta-list">
        <dt>出勤</dt><dd><?= e(clock($current['clock_in'], $current['work_date'])) ?></dd>
        <dt>退勤</dt><dd><?= e(clock($current['clock_out'], $current['work_date']) ?: '未打刻') ?></dd>
        <dt>休憩</dt><dd><?= e($current['break_minutes']) ?> 分</dd>
        <?php if ($current['clock_out']): ?><dt>実働</dt><dd><?= e(hm($current['work_minutes'])) ?></dd><?php endif; ?>
      </dl>
    <?php endif; ?>
    <p class="muted small">勤務日を変えると、その日の記録を読み込み直します。</p>
    <p class="muted small">同じ日の申請中の修正は 1 件までです。<?= e(\App\Service\CorrectionService::MAX_PAST_DAYS) ?> 日より前の勤務は管理者に相談してください。</p>
  </aside>
</div>
