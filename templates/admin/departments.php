<?php /** @var list<array<string,mixed>> $rows @var array<string,string> $errors @var array<string,string> $values */ ?>
<div class="page-head"><div><h1 class="h1">部署管理</h1><p class="muted">部署は承認の範囲 (承認者は自部署の申請を承認) と集計に使います。</p></div></div>
<div class="detail-grid">
  <section class="card card-flush">
    <?php if ($rows === []): ?>
      <?= empty_state('部署が登録されていません', '右のフォームから登録してください。') ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>部署名・並び順</th><th class="num">在籍</th><th>状態</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($rows as $d): ?>
              <tr class="<?= (int) $d['is_active'] ? '' : 'is-muted' ?>">
                <td>
                  <form method="post" action="/admin/departments/<?= e($d['id']) ?>" class="inline-edit" data-loading><?= csrf_field() ?>
                    <input type="text" name="name" value="<?= e($d['name']) ?>" maxlength="50" required aria-label="部署名">
                    <input type="number" name="sort_order" value="<?= e($d['sort_order']) ?>" min="0" max="9999" class="input-narrow" aria-label="並び順">
                    <button type="submit" class="button button-sm">保存</button>
                  </form>
                </td>
                <td class="num"><?= e($d['member_count']) ?> 人</td>
                <td><?= (int) $d['is_active'] ? badge('有効', 'success') : badge('無効', 'neutral') ?></td>
                <td>
                  <form method="post" action="/admin/departments/<?= e($d['id']) ?>/toggle" class="inline-form"><?= csrf_field() ?>
                    <button type="submit" class="button button-ghost button-sm"<?= (int) $d['is_active'] ? ' data-confirm="部署「' . e($d['name']) . '」を無効にしますか？"' : '' ?>><?= (int) $d['is_active'] ? '無効にする' : '有効に戻す' ?></button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
  <aside class="card">
    <h2 class="h3">部署を登録</h2>
    <form method="post" action="/admin/departments" class="form-stack" data-loading novalidate><?= csrf_field() ?>
      <label class="field"><span class="label">部署名<span class="req">必須</span></span><input type="text" name="name" value="<?= e($values['name']) ?>" maxlength="50" required<?= invalid($errors, 'name') ?>><?= field_error($errors, 'name') ?></label>
      <label class="field"><span class="label">並び順</span><input type="number" name="sort_order" value="<?= e($values['sort_order']) ?>" min="0" max="9999"<?= invalid($errors, 'sort_order') ?>><?= field_error($errors, 'sort_order') ?></label>
      <button type="submit" class="button button-primary"><?= icon('plus') ?>登録する</button>
    </form>
    <p class="muted small">在籍中の社員がいる部署は無効にできません。部署を削除する機能はありません (過去の集計に使うため)。</p>
  </aside>
</div>
