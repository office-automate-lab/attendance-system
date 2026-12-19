<?php

declare(strict_types=1);

/**
 * 本番運用を始めるときの最初の管理者を作る (デモデータを使わない場合)。
 *   php bin/create-admin.php <メールアドレス> <氏名>
 * パスワードは自動生成して 1 回だけ表示する。ログイン後に変更すること。
 */
require __DIR__ . '/bootstrap.php';

use App\Core\Database;
use App\Repository\UserRepository;

[$email, $name] = [$argv[1] ?? '', $argv[2] ?? ''];
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || trim($name) === '') {
    fwrite(STDERR, "使い方: php bin/create-admin.php <メールアドレス> <氏名>\n");
    exit(1);
}
$pdo = Database::connection();
Database::migrate($pdo);
$users = new UserRepository($pdo);
if ($users->emailExists($email)) {
    fwrite(STDERR, "このメールアドレスは既に登録されています。\n");
    exit(1);
}
$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
do {
    $password = '';
    for ($i = 0; $i < 14; $i++) {
        $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
} while (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password));
$code = 'A' . str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT);
$users->create([
    'employee_code' => $code, 'name' => trim($name), 'name_kana' => '', 'email' => $email,
    'role' => 'admin', 'department_id' => null, 'hire_date' => date('Y-m-d'),
], $password);
echo "管理者を作成しました: {$email} (社員番号 {$code})\n初期パスワード: {$password}\n";
