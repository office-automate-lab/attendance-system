<?php
/** 共通レイアウト (ログイン後) @var string $title @var string $content */
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Session;
use App\Domain\Role;
use App\Service\DashboardService;
use App\Service\Workplace;

$user = Auth::user();
$flashes = Session::takeFlashes();
$workplace = new Workplace(Database::connection());
$pendingCount = 0;
if (can_approve()) {
    $p = (new DashboardService(Database::connection(), $workplace))->pendingApprovals($user);
    $pendingCount = $p['leaves'] + $p['corrections'];
}
$role = Role::tryFrom((string) ($user['role'] ?? ''));
?>
<!DOCTYPE html>
<html lang="ja" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
<title><?= e($title ?? '') ?> | 勤怠・休暇管理</title>
<script src="/assets/js/theme.js"></script>
<link rel="stylesheet" href="/assets/css/app.css">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
</head>
<body>
<a class="skip-link" href="#main">本文へスキップ</a>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <span class="brand-mark"><?= icon('clock') ?></span>
      <span class="brand-name">勤怠・休暇管理<small><?= e($workplace->companyName()) ?></small></span>
    </div>
    <nav class="nav" aria-label="メインメニュー">
      <a class="nav-link<?= nav_active('/') ?>" href="/"><?= icon('home') ?>ダッシュボード</a>
      <div class="nav-section">勤怠</div>
      <a class="nav-link<?= nav_active('/attendance', true) ?>" href="/attendance"><?= icon('clock') ?>打刻</a>
      <a class="nav-link<?= nav_active('/attendance/monthly') ?>" href="/attendance/monthly"><?= icon('list') ?>月別勤務実績</a>
      <a class="nav-link<?= nav_active('/corrections') ?>" href="/corrections"><?= icon('edit') ?>勤怠修正申請</a>
      <div class="nav-section">休暇</div>
      <a class="nav-link<?= nav_active('/leaves') !== '' && nav_active('/leaves/calendar') === '' ? ' is-active' : '' ?>" href="/leaves"><?= icon('plane') ?>休暇申請・履歴</a>
      <a class="nav-link<?= nav_active('/leaves/calendar') ?>" href="/leaves/calendar"><?= icon('calendar') ?>休暇カレンダー</a>
      <?php if (can_approve()): ?>
        <div class="nav-section">承認・集計</div>
        <a class="nav-link<?= nav_active('/approvals') ?>" href="/approvals"><?= icon('check') ?>承認<?php if ($pendingCount > 0): ?><span class="nav-badge" data-pending-badge><?= e($pendingCount) ?></span><?php endif; ?></a>
        <a class="nav-link<?= nav_active('/reports/attendance') ?>" href="/reports/attendance"><?= icon('chart') ?>勤怠一覧</a>
        <a class="nav-link<?= nav_active('/reports/leaves') ?>" href="/reports/leaves"><?= icon('list') ?>休暇一覧</a>
      <?php endif; ?>
      <?php if (is_admin()): ?>
        <div class="nav-section">管理</div>
        <a class="nav-link<?= nav_active('/admin/users') ?>" href="/admin/users"><?= icon('users') ?>社員管理</a>
        <a class="nav-link<?= nav_active('/admin/departments') ?>" href="/admin/departments"><?= icon('building') ?>部署管理</a>
        <a class="nav-link<?= nav_active('/admin/leave-grants') ?>" href="/admin/leave-grants"><?= icon('gift') ?>有給休暇の付与</a>
        <a class="nav-link<?= nav_active('/admin/holidays') ?>" href="/admin/holidays"><?= icon('flag') ?>祝日・休日</a>
        <a class="nav-link<?= nav_active('/admin/announcements') ?>" href="/admin/announcements"><?= icon('bell') ?>お知らせ</a>
        <a class="nav-link<?= nav_active('/admin/audit-logs') ?>" href="/admin/audit-logs"><?= icon('shield') ?>監査ログ</a>
        <a class="nav-link<?= nav_active('/admin/settings') ?>" href="/admin/settings"><?= icon('settings') ?>システム設定</a>
      <?php endif; ?>
    </nav>
  </aside>
  <div class="sidebar-backdrop" data-sidebar-close></div>

  <div class="main-wrap">
    <header class="topbar">
      <button type="button" class="icon-button menu-button" data-sidebar-toggle aria-controls="sidebar" aria-expanded="false" aria-label="メニューを開く"><?= icon('menu') ?></button>
      <div class="topbar-title"><?= e($title ?? '') ?></div>
      <div class="topbar-actions">
        <a class="button button-primary button-sm hide-sm" href="/leaves/new"><?= icon('plus') ?>休暇を申請</a>
        <button type="button" class="icon-button" data-theme-toggle aria-label="ライト/ダークモードを切り替え" title="ライト/ダークモード切り替え">
          <span class="theme-icon-light"><?= icon('moon') ?></span><span class="theme-icon-dark"><?= icon('sun') ?></span>
        </button>
        <details class="user-menu">
          <summary class="user-chip"><span class="avatar"><?= e(mb_substr((string) ($user['name'] ?? ''), 0, 1)) ?></span><span class="hide-sm"><?= e($user['name'] ?? '') ?></span></summary>
          <div class="user-menu-panel">
            <div><strong><?= e($user['name'] ?? '') ?></strong>
              <div class="muted small"><?= e($user['employee_code'] ?? '') ?> / <?= e($user['department_name'] ?? '所属なし') ?><br><?= e($user['email'] ?? '') ?></div>
              <span class="badge badge-info"><?= e($role?->label() ?? '') ?></span>
            </div>
            <a href="/account/password"><?= icon('key') ?>パスワード変更</a>
            <form method="post" action="/logout"><?= csrf_field() ?><button type="submit" class="link-button"><?= icon('logout') ?>ログアウト</button></form>
          </div>
        </details>
      </div>
    </header>

    <main class="content" id="main" tabindex="-1">
      <?= $content ?>
    </main>
  </div>
</div>
<?php require __DIR__ . '/partials/ui.php'; ?>
<script src="/assets/js/app.js"></script>
<?php foreach (App\Core\View::scripts() as $src): ?>
<script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
</body>
</html>
