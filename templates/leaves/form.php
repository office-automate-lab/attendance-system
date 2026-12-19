<?php
/**
 * @var array<string,mixed> $values @var array<string,string> $errors @var list<array<string,mixed>> $types
 * @var array<string,mixed> $balance @var array<string,mixed> $calendar @var string $minDate @var string $maxDate
 */
use_script('/assets/js/lib/leave-days.js', '/assets/js/leave-form.js');
?>
<div class="page-head">
  <div><div class="breadcrumb"><a href="/leaves">休暇申請・履歴</a> / 新規</div><h1 class="h1">休暇の申請</h1></div>
</div>
<div class="detail-grid">
  <div class="card">
    <?php if ($errors !== []): ?><div class="alert alert-error" role="alert" tabindex="-1" data-autofocus>入力内容を確認してください。</div><?php endif; ?>
    <form method="post" action="/leaves" class="form-grid" data-loading data-leave-form data-calendar="<?= json_attr($calendar) ?>" data-available="<?= e($balance['available']) ?>" novalidate>
      <?= csrf_field() ?>
      <fieldset class="field span-2">
        <legend class="label">休暇の種類<span class="req">必須</span></legend>
        <div class="type-options">
          <?php foreach ($types as $t): ?>
            <label class="type-option">
              <input type="radio" name="leave_type_id" value="<?= e($t['id']) ?>" data-category="<?= e($t['category']) ?>" data-half="<?= e($t['allow_half_day']) ?>"<?= checked((string) ($values['leave_type_id'] ?? '') === (string) $t['id']) ?> required>
              <span><strong><?= e($t['name']) ?></strong><small><?= e(\App\Domain\LeaveCategory::from($t['category'])->label()) ?><?= (int) $t['is_paid'] ? '' : ' (無給)' ?></small></span>
            </label>
          <?php endforeach; ?>
        </div>
        <?= field_error($errors, 'leave_type_id') ?>
      </fieldset>
      <fieldset class="field span-2">
        <legend class="label">取得単位</legend>
        <div class="segmented" role="radiogroup">
          <?php foreach (\App\Domain\LeaveUnit::cases() as $u): ?>
            <label><input type="radio" name="unit" value="<?= e($u->value) ?>"<?= checked(($values['unit'] ?? 'full') === $u->value) ?> data-unit><span><?= e($u->label()) ?></span></label>
          <?php endforeach; ?>
        </div>
        <span class="hint" data-half-hint>半休は 1 日だけ指定できます。半休を使えない種類もあります。</span>
        <?= field_error($errors, 'unit') ?>
      </fieldset>
      <label class="field">
        <span class="label">開始日<span class="req">必須</span></span>
        <input type="date" name="start_date" value="<?= e($values['start_date'] ?? '') ?>" min="<?= e($minDate) ?>" max="<?= e($maxDate) ?>" required<?= invalid($errors, 'start_date') ?> data-start>
        <?= field_error($errors, 'start_date') ?>
      </label>
      <label class="field" data-end-field>
        <span class="label">終了日<span class="req">必須</span></span>
        <input type="date" name="end_date" value="<?= e($values['end_date'] ?? '') ?>" min="<?= e($minDate) ?>" max="<?= e($maxDate) ?>" required<?= invalid($errors, 'end_date') ?> data-end>
        <?= field_error($errors, 'end_date') ?>
      </label>
      <div class="span-2 leave-estimate" data-estimate aria-live="polite">
        <span class="muted">日付を選ぶと、休日・祝日を除いた日数の目安を表示します。</span>
      </div>
      <label class="field span-2">
        <span class="label">理由 <small class="muted" data-reason-note>(有給休暇は任意。特別休暇・欠勤は必須)</small></span>
        <textarea name="reason" rows="3" maxlength="500"<?= invalid($errors, 'reason') ?>><?= e($values['reason'] ?? '') ?></textarea>
        <?= field_error($errors, 'reason') ?>
      </label>
      <div class="form-actions span-2"><a class="button" href="/leaves">キャンセル</a><button type="submit" class="button button-primary">申請する</button></div>
    </form>
  </div>
  <aside class="card">
    <h2 class="h3">有給休暇の残日数</h2>
    <?php require dirname(__DIR__) . '/partials/balance.php'; ?>
    <ul class="muted small notes">
      <li>日数は営業日だけを数えます (定休日・祝日・会社休日は数えません)。</li>
      <li>期間が重なる申請中・承認済みの休暇があると申請できません (同じ日の午前半休と午後半休は可)。</li>
      <li>承認前なら、いつでも取り消せます。</li>
    </ul>
  </aside>
</div>
