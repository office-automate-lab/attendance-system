<?php /** @var list<array<string,mixed>> $rows @var \App\Core\Paginator $pager @var array<string,string> $filters @var array<string,string> $groups */
use App\Service\AuditLogger;
?>
<div class="page-head">
  <div><h1 class="h1">監査ログ</h1><p class="muted">ログイン・打刻・申請・承認・設定変更・CSV 出力などの操作の記録です。記録は画面から変更・削除できません。</p></div>
  <div class="actions"><a class="button" href="/admin/audit-logs/export<?= e(query_string($filters)) ?>"><?= icon('download') ?>CSV 出力</a></div>
</div>
<form method="get" action="/admin/audit-logs" class="card filters" role="search" data-loading>
  <label class="field"><span class="label">操作者・内容</span><input type="search" name="keyword" value="<?= e($filters['keyword']) ?>" maxlength="50"></label>
  <label class="field"><span class="label">操作の種類</span>
    <select name="action"><option value="">すべて</option><?php foreach ($groups as $k => $label): ?><option value="<?= e($k) ?>"<?= selected($filters['action'], $k) ?>><?= e($label) ?></option><?php endforeach; ?></select>
  </label>
  <label class="field"><span class="label">日付 (から)</span><input type="date" name="from" value="<?= e($filters['from']) ?>"></label>
  <label class="field"><span class="label">日付 (まで)</span><input type="date" name="to" value="<?= e($filters['to']) ?>"></label>
  <div class="filters-actions"><button type="submit" class="button"><?= icon('search') ?>検索</button><a class="button button-ghost" href="/admin/audit-logs">クリア</a></div>
</form>
<section class="card card-flush">
  <?php if ($rows === []): ?>
    <?= empty_state('該当する記録はありません', '条件を変えて検索してください。') ?>
  <?php else: ?>
    <div class="table-wrap"><table class="table table-compact">
      <thead><tr><th>日時</th><th>操作者</th><th>操作</th><th>内容</th><th>IP アドレス</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="nowrap small"><?= e(sdatetime($r['created_at'])) ?></td>
            <td class="nowrap"><?= e($r['user_name'] !== '' ? $r['user_name'] : '-') ?></td>
            <td class="nowrap"><?= badge(AuditLogger::label($r['action']), str_contains($r['action'], 'failed') || str_contains($r['action'], 'deactivate') || str_contains($r['action'], 'delete') ? 'danger' : 'neutral') ?></td>
            <td class="small"><?= e($r['summary']) ?></td>
            <td class="nowrap small muted"><?= e($r['ip_address']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
<p class="muted small"><?= e($pager->total) ?> 件中 <?= e($pager->from()) ?>〜<?= e($pager->to()) ?> 件を表示</p>
<?= pagination($pager, $filters, '/admin/audit-logs') ?>
