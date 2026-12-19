<?php /** ログイン前のレイアウト @var string $title @var string $content */
$flashes = \App\Core\Session::takeFlashes();
?>
<!DOCTYPE html>
<html lang="ja" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title><?= e($title ?? '') ?> | 勤怠・休暇管理</title>
<script src="/assets/js/theme.js"></script>
<link rel="stylesheet" href="/assets/css/app.css">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
</head>
<body class="guest">
<main class="guest-main" id="main">
  <?= $content ?>
</main>
<?php require __DIR__ . '/partials/ui.php'; ?>
<script src="/assets/js/app.js"></script>
</body>
</html>
