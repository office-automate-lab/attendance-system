<?php /** @var array<string,mixed> $values @var array<string,string> $errors @var list<array<string,mixed>> $types */
use App\Domain\LeaveCategory;
?>
<div class="page-head"><div><h1 class="h1">システム設定</h1><p class="muted">就業ルールは今後の打刻・計算から使われます (保存済みの勤怠は再計算しません)。</p></div></div>
<?php if ($errors !== []): ?><div class="alert alert-error" role="alert" tabindex="-1" data-autofocus>入力内容を確認してください。</div><?php endif; ?>
<form method="post" action="/admin/settings" class="settings-form" data-loading novalidate><?= csrf_field() ?>
  <section class="card">
    <h2 class="h3">会社</h2>
    <div class="form-grid">
      <label class="field span-2"><span class="label">会社名<span class="req">必須</span></span><input type="text" name="company_name" value="<?= e($values['company_name']) ?>" maxlength="100"<?= invalid($errors, 'company_name') ?>><?= field_error($errors, 'company_name') ?></label>
    </div>
  </section>
  <section class="card">
    <h2 class="h3">勤務時間</h2>
    <div class="form-grid">
      <label class="field"><span class="label">始業時刻</span><input type="time" name="work_start" value="<?= e($values['work_start']) ?>"<?= invalid($errors, 'work_start') ?>><span class="hint">修正申請の初期値・画面表示に使います</span><?= field_error($errors, 'work_start') ?></label>
      <label class="field"><span class="label">終業時刻</span><input type="time" name="work_end" value="<?= e($values['work_end']) ?>"<?= invalid($errors, 'work_end') ?>><?= field_error($errors, 'work_end') ?></label>
      <div class="field"><span class="label">所定労働時間 (1 日)</span>
        <span class="input-suffix"><input type="number" name="scheduled_work_hours" value="<?= e($values['scheduled_work_hours']) ?>" min="1" max="16" aria-label="時間"<?= invalid($errors, 'scheduled_work_hours') ?>>時間<input type="number" name="scheduled_work_mins" value="<?= e($values['scheduled_work_mins']) ?>" min="0" max="59" aria-label="分"<?= invalid($errors, 'scheduled_work_mins') ?>>分</span>
        <span class="hint">これを超えた平日の実働を残業として集計します</span><?= field_error($errors, 'scheduled_work_hours') ?><?= field_error($errors, 'scheduled_work_mins') ?></div>
      <label class="field"><span class="label">日付の切り替え時刻</span><span class="input-suffix"><input type="number" name="day_change_hour" value="<?= e($values['day_change_hour']) ?>" min="0" max="12"<?= invalid($errors, 'day_change_hour') ?>>時</span>
        <span class="hint">この時刻より前の打刻は前日の勤務として扱います (深夜の退勤用)</span><?= field_error($errors, 'day_change_hour') ?></label>
      <div class="field span-2"><span class="label">休憩の自動控除</span>
        <label class="checkbox"><input type="checkbox" name="auto_break_enabled" value="1"<?= checked($values['auto_break_enabled'] === '1') ?>>休憩を 1 回も記録していない日は、自動で休憩を差し引く</label>
        <span class="input-suffix">勤務 (拘束) 時間が<input type="number" name="auto_break_threshold_minutes" value="<?= e($values['auto_break_threshold_minutes']) ?>" min="0" max="1440" aria-label="基準 (分)"<?= invalid($errors, 'auto_break_threshold_minutes') ?>>分を超えたら<input type="number" name="default_break_minutes" value="<?= e($values['default_break_minutes']) ?>" min="0" max="240" aria-label="差し引く休憩 (分)"<?= invalid($errors, 'default_break_minutes') ?>>分を差し引く</span>
        <?= field_error($errors, 'auto_break_threshold_minutes') ?><?= field_error($errors, 'default_break_minutes') ?></div>
      <fieldset class="field span-2"><legend class="label">定休曜日</legend>
        <div class="weekday-options"><?php foreach (WEEKDAYS as $i => $w): ?><label class="checkbox"><input type="checkbox" name="weekly_holidays[]" value="<?= e($i) ?>"<?= checked(in_array((string) $i, $values['weekly_holidays'], true)) ?>><?= e($w) ?></label><?php endforeach; ?></div>
        <span class="hint">祝日・会社休日は「祝日・休日」画面で登録します</span><?= field_error($errors, 'weekly_holidays') ?></fieldset>
      <label class="field"><span class="label">残業の警告ライン (月)</span><span class="input-suffix"><input type="number" name="overtime_alert_hours" value="<?= e($values['overtime_alert_hours']) ?>" min="1" max="300"<?= invalid($errors, 'overtime_alert_hours') ?>>時間</span>
        <span class="hint">勤怠一覧・勤務実績で強調表示します</span><?= field_error($errors, 'overtime_alert_hours') ?></label>
    </div>
  </section>
  <section class="card">
    <h2 class="h3">セキュリティ</h2>
    <div class="form-grid">
      <label class="field"><span class="label">自動ログアウトまでの時間</span><span class="input-suffix"><input type="number" name="session_timeout_minutes" value="<?= e($values['session_timeout_minutes']) ?>" min="5" max="1440"<?= invalid($errors, 'session_timeout_minutes') ?>>分</span>
        <span class="hint">この時間操作がなければログアウトします</span><?= field_error($errors, 'session_timeout_minutes') ?></label>
    </div>
  </section>
  <div class="form-actions"><button type="submit" class="button button-primary">設定を保存</button></div>
</form>

<section class="card card-flush" id="leave-types">
  <div class="card-head pad"><h2 class="h3">休暇種別</h2><span class="muted small">年次有給休暇・欠勤はシステムが使うため、無効化・有給/無給の変更はできません。</span></div>
  <div class="table-wrap"><table class="table table-compact">
    <tbody>
      <?php foreach ($types as $t): $system = $t['code'] !== null; ?>
        <tr>
          <td colspan="7">
            <form method="post" action="/admin/leave-types/<?= e($t['id']) ?>" class="type-row" data-loading><?= csrf_field() ?>
              <input type="text" name="name" value="<?= e($t['name']) ?>" maxlength="30" required aria-label="名称">
              <span class="small"><?= e(LeaveCategory::from($t['category'])->label()) ?></span>
              <label class="checkbox small"><input type="checkbox" name="is_paid" value="1"<?= checked((int) $t['is_paid']) ?><?= $system ? ' disabled' : '' ?>>有給</label>
              <label class="checkbox small"><input type="checkbox" name="allow_half_day" value="1"<?= checked((int) $t['allow_half_day']) ?>>半休可</label>
              <input type="number" name="sort_order" value="<?= e($t['sort_order']) ?>" min="0" max="9999" class="input-narrow" aria-label="並び順">
              <label class="checkbox small"><input type="checkbox" name="is_active" value="1"<?= checked((int) $t['is_active']) ?><?= $system ? ' disabled' : '' ?>>有効</label>
              <button type="submit" class="button button-sm">保存</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <form method="post" action="/admin/leave-types" class="type-row type-row-new" data-loading><?= csrf_field() ?>
    <input type="text" name="name" maxlength="30" placeholder="新しい特別休暇の名称 (例: リフレッシュ休暇)" required aria-label="新しい休暇種別の名称">
    <label class="checkbox small"><input type="checkbox" name="is_paid" value="1" checked>有給</label>
    <label class="checkbox small"><input type="checkbox" name="allow_half_day" value="1">半休可</label>
    <input type="number" name="sort_order" value="50" min="0" max="9999" class="input-narrow" aria-label="並び順">
    <button type="submit" class="button button-sm button-primary"><?= icon('plus') ?>追加</button>
  </form>
</section>
