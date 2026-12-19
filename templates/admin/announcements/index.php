<?php /** @var list<array<string,mixed>> $rows @var \App\Core\Paginator $pager @var string $today */ ?>
<div class="page-head">
  <div><h1 class="h1">お知らせ管理</h1><p class="muted">掲載期間中のお知らせが全員のダッシュボードに表示されます。</p></div>
  <div class="actions"><a class="button button-primary" href="/admin/announcements/new"><?= icon('plus') ?>お知らせを登録</a></div>
</div>
<section class="card card-flush">
  <?php if ($rows === []): ?>
    <?= empty_state('お知らせはありません', '社内への連絡事項を登録できます。', '<a class="button" href="/admin/announcements/new">お知らせを登録</a>') ?>
  <?php else: ?>
    <div class="table-wrap"><table class="table table-hover">
      <thead><tr><th>件名</th><th>掲載期間</th><th>状態</th><th>登録者</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($rows as $a):
          $state = $a['publish_from'] > $today ? ['掲載前', 'warning'] : ($a['publish_until'] !== null && $a['publish_until'] < $today ? ['終了', 'neutral'] : ['掲載中', 'success']); ?>
          <tr>
            <td><?php if ((int) $a['is_important']): ?><span class="badge badge-danger">重要</span> <?php endif; ?><strong><?= e($a['title']) ?></strong></td>
            <td class="nowrap small"><?= e(wdate($a['publish_from'])) ?> 〜 <?= $a['publish_until'] ? e(wdate($a['publish_until'])) : '期限なし' ?></td>
            <td><?= badge($state[0], $state[1]) ?></td>
            <td class="nowrap small muted"><?= e($a['created_by_name'] ?? '') ?></td>
            <td class="nowrap">
              <a class="button button-ghost button-sm" href="/admin/announcements/<?= e($a['id']) ?>/edit">編集</a>
              <form method="post" action="/admin/announcements/<?= e($a['id']) ?>/delete" class="inline-form"><?= csrf_field() ?>
                <button type="submit" class="button button-danger-ghost button-sm" data-confirm="お知らせ「<?= e($a['title']) ?>」を削除しますか？ 元に戻せません。">削除</button></form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
<?= pagination($pager, [], '/admin/announcements') ?>
