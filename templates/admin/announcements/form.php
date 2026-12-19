<?php /** @var ?array<string,mixed> $a @var array<string,mixed> $values @var array<string,string> $errors */ ?>
<div class="page-head"><div><div class="breadcrumb"><a href="/admin/announcements">お知らせ管理</a> / <?= $a === null ? '新規' : '編集' ?></div><h1 class="h1"><?= $a === null ? 'お知らせの登録' : 'お知らせの編集' ?></h1></div></div>
<div class="card narrow-lg">
  <?php if ($errors !== []): ?><div class="alert alert-error" role="alert" tabindex="-1" data-autofocus>入力内容を確認してください。</div><?php endif; ?>
  <form method="post" action="<?= $a === null ? '/admin/announcements' : '/admin/announcements/' . e($a['id']) ?>" class="form-grid" data-loading novalidate><?= csrf_field() ?>
    <label class="field span-2"><span class="label">件名<span class="req">必須</span></span><input type="text" name="title" value="<?= e($values['title']) ?>" maxlength="100" required<?= invalid($errors, 'title') ?>><?= field_error($errors, 'title') ?></label>
    <label class="field span-2"><span class="label">本文<span class="req">必須</span></span><textarea name="body" rows="6" maxlength="2000" required<?= invalid($errors, 'body') ?>><?= e($values['body']) ?></textarea><?= field_error($errors, 'body') ?></label>
    <label class="field"><span class="label">掲載開始日<span class="req">必須</span></span><input type="date" name="publish_from" value="<?= e($values['publish_from']) ?>" required<?= invalid($errors, 'publish_from') ?>><?= field_error($errors, 'publish_from') ?></label>
    <label class="field"><span class="label">掲載終了日</span><input type="date" name="publish_until" value="<?= e($values['publish_until'] ?? '') ?>"<?= invalid($errors, 'publish_until') ?>><span class="hint">空欄なら期限なし</span><?= field_error($errors, 'publish_until') ?></label>
    <label class="field checkbox span-2"><input type="checkbox" name="is_important" value="1"<?= checked((int) ($values['is_important'] ?? 0)) ?>>重要なお知らせとして先頭に表示する</label>
    <div class="form-actions span-2"><a class="button" href="/admin/announcements">キャンセル</a><button type="submit" class="button button-primary">保存する</button></div>
  </form>
</div>
