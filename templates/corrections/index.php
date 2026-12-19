<?php /** @var list<array<string,mixed>> $rows @var \App\Core\Paginator $pager @var string $status */ ?>
<div class="page-head">
  <div><h1 class="h1">勤怠修正申請</h1><p class="muted">打刻の押し忘れ・押し間違いを修正するための申請です。承認されると勤怠に反映されます。</p></div>
  <div class="actions"><a class="button button-primary" href="/corrections/new"><?= icon('plus') ?>修正を申請</a></div>
</div>
<nav class="tabs" aria-label="状態で絞り込み">
  <?php foreach (['' => 'すべて', 'pending' => '申請中', 'approved' => '承認済み', 'rejected' => '却下', 'cancelled' => '取消'] as $k => $label): ?>
    <a class="tab<?= $status === $k ? ' is-active' : '' ?>" href="/corrections<?= e(query_string(['status' => $k])) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>
<section class="card card-flush">
  <?php if ($rows === []): ?>
    <?= empty_state('修正申請はありません', '打刻を忘れた日は「修正を申請」から申請できます。', '<a class="button" href="/corrections/new">修正を申請</a>') ?>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table table-hover">
        <thead><tr><th>勤務日</th><th>修正前</th><th>修正後</th><th>理由</th><th>状態</th><th>承認者・コメント</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="nowrap"><?= e(wdate($r['work_date'])) ?></td>
              <td class="nowrap small muted"><?= $r['before_clock_in'] ? e(clock($r['before_clock_in'], $r['work_date'])) . '〜' . e(clock($r['before_clock_out'], $r['work_date']) ?: '未打刻') : '記録なし' ?></td>
              <td class="nowrap"><?= e(clock($r['clock_in'], $r['work_date'])) ?>〜<?= e(clock($r['clock_out'], $r['work_date'])) ?> <span class="small muted">休憩 <?= e($r['break_minutes']) ?> 分</span></td>
              <td class="cell-text small"><?= e($r['reason']) ?></td>
              <td><?= status_badge($r['status']) ?></td>
              <td class="small"><?= e($r['approver_name'] ?? '') ?><?= $r['decision_comment'] !== '' ? '<br><span class="muted">' . e($r['decision_comment']) . '</span>' : '' ?></td>
              <td>
                <?php if ($r['status'] === 'pending'): ?>
                  <form method="post" action="/corrections/<?= e($r['id']) ?>/cancel" class="inline-form"><?= csrf_field() ?>
                    <button type="submit" class="button button-danger-ghost button-sm" data-confirm="<?= e(wdate($r['work_date'])) ?> の修正申請を取り消しますか？">取消</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?= pagination($pager, ['status' => $status], '/corrections') ?>
