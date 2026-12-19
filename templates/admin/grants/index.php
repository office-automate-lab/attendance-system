<?php
/**
 * @var list<array<string,mixed>> $users @var list<array<string,mixed>> $allUsers @var array<int,array<string,float>> $balances
 * @var array<int,float> $rules @var int $expiryMonths @var array<int,string> $departments @var array<string,mixed> $filters
 * @var array<string,string> $errors @var array<string,mixed> $values @var string $today @var ?list<array<string,mixed>> $result
 */
?>
<div class="page-head">
  <div><h1 class="h1">有給休暇の付与</h1><p class="muted">付与ルールに従った一括付与と、個別の付与を行います。</p></div>
</div>
<div class="alert alert-info">付与日数・有効期限は会社の規程に合わせて設定してください。本システムは労働基準法などの法令に適合することを保証しません (パートタイマーの比例付与・時間単位の有給には対応していません)。</div>

<?php if ($result !== null): ?>
  <section class="card">
    <h2 class="h3">付与した内容</h2>
    <ul class="result-list">
      <?php foreach ($result as $g): ?><li><?= e($g['name']) ?>: 勤続 <?= e($g['service_months']) ?> か月 → <?= e(days($g['days'])) ?> 日 (付与日 <?= e(wdate($g['grant_date'])) ?>、<?= e(wdate($g['expires_on'])) ?> まで有効)</li><?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

<div class="grid-3">
  <section class="card">
    <h2 class="h3">一括付与</h2>
    <form method="post" action="/admin/leave-grants/run" class="form-stack" data-loading><?= csrf_field() ?>
      <label class="field"><span class="label">基準日</span><input type="date" name="as_of" value="<?= e($today) ?>" required></label>
      <p class="muted small">基準日までに勤続月数が付与ルールの段階に達した社員に付与します。付与済みの段階は二重に付与しません。基準日に既に失効している段階は付与しません。</p>
      <button type="submit" class="button button-primary" data-confirm="基準日までに到達した段階の有給休暇を一括で付与しますか？"><?= icon('gift') ?>一括付与を実行</button>
    </form>
  </section>
  <section class="card">
    <h2 class="h3">個別付与</h2>
    <form method="post" action="/admin/leave-grants/manual" class="form-stack" data-loading novalidate><?= csrf_field() ?>
      <label class="field"><span class="label">社員<span class="req">必須</span></span>
        <select name="user_id" required<?= invalid($errors, 'user_id') ?>><option value="">選択してください</option><?php foreach ($allUsers as $u): ?><option value="<?= e($u['id']) ?>"<?= selected($values['user_id'], $u['id']) ?>><?= e($u['employee_code'] . ' ' . $u['name']) ?></option><?php endforeach; ?></select>
        <?= field_error($errors, 'user_id') ?></label>
      <div class="form-row">
        <label class="field"><span class="label">日数<span class="req">必須</span></span><input type="number" name="days" value="<?= e($values['days']) ?>" min="0.5" max="40" step="0.5" required<?= invalid($errors, 'days') ?>><?= field_error($errors, 'days') ?></label>
        <label class="field"><span class="label">付与日<span class="req">必須</span></span><input type="date" name="grant_date" value="<?= e($values['grant_date']) ?>" required<?= invalid($errors, 'grant_date') ?>><?= field_error($errors, 'grant_date') ?></label>
      </div>
      <label class="field"><span class="label">理由<span class="req">必須</span></span><input type="text" name="note" value="<?= e($values['note']) ?>" maxlength="200" placeholder="例: 中途入社時の調整" required<?= invalid($errors, 'note') ?>><?= field_error($errors, 'note') ?></label>
      <button type="submit" class="button" data-confirm="この内容で有給休暇を付与しますか？"><?= icon('plus') ?>付与する</button>
    </form>
  </section>
  <section class="card">
    <h2 class="h3">付与ルール</h2>
    <form method="post" action="/admin/leave-grants/rules" class="form-stack" data-loading><?= csrf_field() ?>
      <table class="table table-compact rules-table">
        <thead><tr><th>勤続 (か月)</th><th>付与日数</th></tr></thead>
        <tbody>
          <?php $i = 0; foreach ($rules as $m => $d): ?>
            <tr><td><input type="number" name="months[]" value="<?= e($m) ?>" min="0" max="600" aria-label="勤続月数"></td><td><input type="number" name="days[]" value="<?= e(days($d)) ?>" min="0.5" max="40" step="0.5" aria-label="付与日数"></td></tr>
          <?php $i++; endforeach; ?>
          <?php for ($k = 0; $k < 2; $k++): ?>
            <tr><td><input type="number" name="months[]" value="" min="0" max="600" aria-label="勤続月数 (追加)"></td><td><input type="number" name="days[]" value="" min="0.5" max="40" step="0.5" aria-label="付与日数 (追加)"></td></tr>
          <?php endfor; ?>
        </tbody>
      </table>
      <label class="field"><span class="label">有効期限 (付与日から)</span><span class="input-suffix"><input type="number" name="expiry_months" value="<?= e($expiryMonths) ?>" min="1" max="120" required>か月</span></label>
      <p class="muted small">最後の行のあとは 12 か月ごとに同じ日数を付与します。行を削除するには両方の欄を空にします。変更は次回の一括付与から使われます。法令への適合はシステムでは保証しないため、就業規則と照らして設定してください。</p>
      <button type="submit" class="button" data-confirm="付与ルールを保存しますか？">ルールを保存</button>
    </form>
  </section>
</div>

<section class="card card-flush">
  <div class="card-head pad"><h2 class="h3">社員ごとの残日数 (<?= e(wdate($today)) ?> 時点)</h2>
    <form method="get" action="/admin/leave-grants" class="filters-inline" role="search">
      <select name="department_id" aria-label="部署"><option value="">すべての部署</option><?php foreach ($departments as $id => $name): ?><option value="<?= e($id) ?>"<?= selected($filters['department_id'], $id) ?>><?= e($name) ?></option><?php endforeach; ?></select>
      <input type="search" name="keyword" value="<?= e($filters['keyword']) ?>" placeholder="氏名・社員番号" aria-label="氏名・社員番号">
      <button type="submit" class="button button-sm"><?= icon('search') ?>絞り込み</button>
    </form>
  </div>
  <?php if ($users === []): ?>
    <?= empty_state('該当する社員がいません') ?>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table table-hover table-compact">
        <thead><tr><th>社員番号</th><th>氏名</th><th>部署</th><th>入社日</th><th class="num">有効な付与</th><th class="num">使用</th><th class="num">残日数</th><th class="num">90 日以内に失効</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($users as $u): $b = $balances[(int) $u['id']] ?? ['granted' => 0, 'used' => 0, 'remaining' => 0, 'expiring' => 0]; ?>
            <tr>
              <td class="muted nowrap"><?= e($u['employee_code']) ?></td>
              <td class="nowrap"><?= e($u['name']) ?></td>
              <td class="nowrap"><?= e($u['department_name'] ?? '') ?></td>
              <td class="nowrap"><?= e(wdate($u['hire_date'])) ?></td>
              <td class="num"><?= e(days($b['granted'])) ?></td>
              <td class="num"><?= e(days($b['used'])) ?></td>
              <td class="num strong"><?= e(days($b['remaining'])) ?></td>
              <td class="num<?= $b['expiring'] > 0 ? ' text-warning' : '' ?>"><?= e(days($b['expiring'])) ?></td>
              <td><a class="button button-ghost button-sm" href="/admin/leave-grants/<?= e($u['id']) ?>">履歴</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
