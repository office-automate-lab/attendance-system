<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repository\UserRepository;

final class AuthController extends Controller
{
    public const MIN_PASSWORD = 10;

    public function showLogin(Request $req): Response
    {
        if (Auth::check()) {
            return $this->redirect('/');
        }
        return Response::html(View::render('auth/login', ['title' => 'ログイン', 'email' => '', 'error' => null, 'company' => $this->workplace->companyName()], 'layout-guest'));
    }

    public function login(Request $req): Response
    {
        $email = mb_strtolower($req->input('email'));
        $password = (string) ($req->post['password'] ?? '');
        $users = new UserRepository($this->pdo);
        $user = $email !== '' ? $users->findByEmail($email) : null;
        $error = 'メールアドレスまたはパスワードが正しくありません。';

        if ($user !== null && $user['locked_until'] !== null && $user['locked_until'] > date('Y-m-d H:i:s')) {
            $error = 'ログインに連続して失敗したため、一時的にロックしています。' . UserRepository::LOCK_MINUTES . '分後にお試しいただくか、管理者に解除を依頼してください。';
            $this->audit->log('auth.login_failed', 'user', (int) $user['id'], 'ロック中のログイン', null, (string) $user['name']);
        } elseif ($user !== null && (int) $user['is_active'] === 1 && password_verify($password, $user['password_hash'])) {
            $rehash = password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT) ? password_hash($password, PASSWORD_DEFAULT) : null;
            $users->recordSuccess((int) $user['id'], $rehash);
            Auth::login((int) $user['id'], (int) $user['session_version']);
            $this->audit->log('auth.login', 'user', (int) $user['id'], 'ログイン', $user);
            return $this->redirect('/', 'ログインしました。');
        } elseif ($user !== null) {
            $users->recordFailure((int) $user['id']);
            $this->audit->log('auth.login_failed', 'user', (int) $user['id'], (int) $user['is_active'] === 1 ? 'パスワードの誤り' : '無効なアカウント', null, (string) $user['name']);
        } else {
            // 存在しないメールアドレスでも処理時間をそろえる (アカウントの有無を推測されないように)
            password_hash($password, PASSWORD_DEFAULT);
            $this->audit->log('auth.login_failed', 'user', null, '未登録のメールアドレス', null, mb_substr($email, 0, 50));
        }

        return Response::html(View::render('auth/login', [
            'title' => 'ログイン', 'email' => $email, 'error' => $error, 'company' => $this->workplace->companyName(),
        ], 'layout-guest'), 422);
    }

    public function logout(Request $req): Response
    {
        $this->audit->log('auth.logout', 'user', $this->userId(), 'ログアウト');
        Auth::logout();
        Session::start();
        Session::flash('success', 'ログアウトしました。');
        return Response::redirect('/login');
    }

    public function showPassword(Request $req): Response
    {
        return $this->view('auth/password', ['title' => 'パスワード変更', 'errors' => []]);
    }

    public function changePassword(Request $req): Response
    {
        $current = (string) ($req->post['current_password'] ?? '');
        $new = (string) ($req->post['new_password'] ?? '');
        $confirm = (string) ($req->post['new_password_confirmation'] ?? '');
        $users = new UserRepository($this->pdo);
        $errors = [];

        $hash = $users->passwordHash($this->userId());
        if ($hash === null || !password_verify($current, $hash)) {
            $errors['current_password'] = '現在のパスワードが正しくありません。';
        }
        $policy = self::passwordPolicyError($new);
        if ($policy !== null) {
            $errors['new_password'] = $policy;
        } elseif ($new !== $confirm) {
            $errors['new_password_confirmation'] = '確認用のパスワードが一致しません。';
        } elseif ($new === $current) {
            $errors['new_password'] = '現在と違うパスワードを入力してください。';
        }
        if ($errors !== []) {
            return $this->view('auth/password', ['title' => 'パスワード変更', 'errors' => $errors], 422);
        }
        $version = $users->updatePassword($this->userId(), $new);
        // 自分のセッションは新しい版数で続ける (他の端末は次の操作でログアウトされる)
        Auth::login($this->userId(), $version);
        $this->audit->log('auth.password_changed', 'user', $this->userId(), 'パスワードを変更 (他の端末のセッションを無効化)');
        return $this->redirect('/', 'パスワードを変更しました。他の端末ではログアウトされます。');
    }

    public static function passwordPolicyError(string $password): ?string
    {
        if (strlen($password) < self::MIN_PASSWORD || strlen($password) > 72) {
            return 'パスワードは' . self::MIN_PASSWORD . '〜72文字で入力してください。';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'パスワードには英字と数字を両方含めてください。';
        }
        return null;
    }
}
