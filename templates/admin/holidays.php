<?php /** @var int $year @var list<int> $years @var list<array<string,mixed>> $rows @var array<string,string> $errors @var array<string,string> $values @var string $weekly */ ?>
<div class="page-head">
  <div><h1 class="h1">祝日・休日設定</h1><p class="muted">ここに登録した日と定休曜日 (<?= e($weekly ?: 'なし') ?>、システム設定で変更) は休暇日数に数えず、勤務すると休日労働になります。</p></div>
</div>
<nav class="tabs" aria-label="年">
  <?php foreach ($years as $y): ?><a class="tab<?= $y === $year ? ' is-active' : '' ?>" href="/admin/holidays?year=<?= e($y) ?>"><?= e($y) ?>年</a><?php endforeach; ?>
</nav>
<div class="detail-grid">
  <section class="card card-flush">
    <?php if ($rows === []): ?>
      <?= empty_state($year . '年の祝日・休日は登録されていません', '右のフォームから登録してください。') ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table table-compact">
          <thead><tr><th>日付</th><th>名称</th><th>種類</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($rows as $h): ?>
              <tr>
                <td class="nowrap"><?= e(wdate($h['holiday_date'])) ?></td>
                <td><?= e($h['name']) ?></td>
                <td><?= $h['kind'] === 'national' ? badge('国民の祝日', 'info') : badge('会社休日', 'neutral') ?></td>
                <td><form method="post" action="/admin/holidays/<?= e($h['id']) ?>/delete" class="inline-form"><?= csrf_field() ?>
                  <button type="submit" class="button button-danger-ghost button-sm" data-confirm="<?= e(wdate($h['holiday_date'])) ?> (<?= e($h['name']) ?>) を休日から削除しますか？"><?= icon('trash') ?>削除</button></form></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
  <aside class="card">
    <h2 class="h3">休日を登録</h2>
    <form method="post" action="/admin/holidays" class="form-stack" data-loading novalidate><?= csrf_field() ?>
      <label class="field"><span class="label">日付<span class="req">必須</span></span><input type="date" name="holiday_date" value="<?= e($values['holiday_date']) ?>" required<?= invalid($errors, 'holiday_date') ?>><?= field_error($errors, 'holiday_date') ?></label>
      <label class="field"><span class="label">名称<span class="req">必須</span></span><input type="text" name="name" value="<?= e($values['name']) ?>" maxlength="50" placeholder="例: 創立記念日" required<?= invalid($errors, 'name') ?>><?= field_error($errors, 'name') ?></label>
      <label class="field"><span class="label">種類</span><select name="kind"><option value="company"<?= selected($values['kind'], 'company') ?>>会社休日</option><option value="national"<?= selected($values['kind'], 'national') ?>>国民の祝日</option></select></label>
      <button type="submit" class="button button-primary"><?= icon('plus') ?>登録する</button>
    </form>
    <p class="muted small">初期データの祝日は 2026〜2027 年分です。翌年以降の祝日 (春分・秋分の日は前年 2 月に官報で公表) は毎年登録してください。登録・削除しても、保存済みの勤怠・承認済みの休暇日数は再計算しません。</p>
  </aside>
</div>
