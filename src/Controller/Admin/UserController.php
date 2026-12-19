<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AuthController;
use App\Controller\Controller;
use App\Core\Database;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Domain\Role;
use App\Repository\DepartmentRepository;
use App\Repository\UserRepository;
use App\Service\LeaveService;

/** 社員の登録・編集・無効化・権限設定 */
final class UserController extends Controller
{
    public function index(Request $req): Response
    {
        $f = [
            'keyword' => mb_substr($req->q('keyword'), 0, 50),
            'department_id' => $req->qInt('department_id'),
            'role' => array_key_exists($req->q('role'), Role::options()) ? $req->q('role') : '',
            'status' => in_array($req->q('status'), ['active', 'inactive', 'all'], true) ? $req->q('status') : 'active',
        ];
        $repo = new UserRepository($this->pdo);
        $pager = Paginator::fromRequest($req, $repo->count($f));
        return $this->view('admin/users/index', [
            'title' => '社員管理',
            'rows' => $repo->search($f, $pager->perPage, $pager->offset()),
            'pager' => $pager,
            'filters' => $f,
            'departments' => (new DepartmentRepository($this->pdo))->options(),
        ]);
    }

    public function create(Request $req): Response
    {
        return $this->form(null, [
            'employee_code' => '', 'name' => '', 'name_kana' => '', 'email' => '', 'role' => 'employee',
            'department_id' => '', 'hire_date' => $this->today(), 'password' => '',
        ], []);
    }

    public function store(Request $req): Response
    {
        [$data, $errors] = $this->validate($req, null);
        $password = (string) ($req->post['password'] ?? '');
        $policy = AuthController::passwordPolicyError($password);
        if ($policy !== null) {
            $errors['password'] = $policy;
        }
        if ($errors !== []) {
            return $this->form(null, $data + ['password' => ''], $errors, 422);
        }
        $id = Database::transaction($this->pdo, function () use ($data, $password): int {
            $id = (new UserRepository($this->pdo))->create($data, $password);
            $this->audit->log('user.create', 'user', $id, sprintf('%s (%s) を登録 / 権限: %s', $data['name'], $data['employee_code'], Role::from($data['role'])->label()));
            return $id;
        });
        return $this->redirect("/admin/users/{$id}/edit", "{$data['name']} さんを登録しました。初期パスワードを本人に伝えてください。");
    }

    public function edit(Request $req, array $p): Response
    {
        $user = $this->found((new UserRepository($this->pdo))->find($p['id']));
        return $this->form($user, $user, []);
    }

    public function update(Request $req, array $p): Response
    {
        $repo = new UserRepository($this->pdo);
        $user = $this->found($repo->find($p['id']));
        [$data, $errors] = $this->validate($req, $user);
        if ($errors !== []) {
            return $this->form($user, $data, $errors, 422);
        }
        Database::transaction($this->pdo, function () use ($repo, $user, $data): void {
            $repo->update((int) $user['id'], $data);
            $changes = [];
            foreach (['employee_code' => '社員番号', 'name' => '氏名', 'email' => 'メール', 'role' => '権限', 'department_id' => '部署', 'hire_date' => '入社日'] as $k => $label) {
                if ((string) $user[$k] !== (string) ($data[$k] ?? '')) {
                    $changes[] = $k === 'role'
                        ? "権限 " . Role::from((string) $user['role'])->label() . ' → ' . Role::from($data['role'])->label()
                        : $label;
                }
            }
            $this->audit->log('user.update', 'user', (int) $user['id'], "{$data['name']} を編集" . ($changes ? ' (' . implode('、', $changes) . ')' : ''));
        });
        return $this->redirect("/admin/users/{$user['id']}/edit", '社員情報を保存しました。');
    }

    public function deactivate(Request $req, array $p): Response
    {
        $repo = new UserRepository($this->pdo);
        $user = $this->found($repo->find($p['id']));
        if ((int) $user['id'] === $this->userId()) {
            return $this->redirect("/admin/users/{$user['id']}/edit", '自分自身は無効化できません。', 'error');
        }
        if ($user['role'] === 'admin' && $repo->countActiveAdmins() <= 1) {
            return $this->redirect("/admin/users/{$user['id']}/edit", '有効な管理者が 1 人だけのため無効化できません。', 'error');
        }
        $repo->setActive((int) $user['id'], false);
        $this->audit->log('user.deactivate', 'user', (int) $user['id'], "{$user['name']} を無効化 (ログイン不可・ログイン中のセッションも終了)");
        return $this->redirect("/admin/users/{$user['id']}/edit", "{$user['name']} さんを無効にしました。ログインできなくなります。");
    }

    public function activate(Request $req, array $p): Response
    {
        $repo = new UserRepository($this->pdo);
        $user = $this->found($repo->find($p['id']));
        $repo->setActive((int) $user['id'], true);
        $this->audit->log('user.activate', 'user', (int) $user['id'], "{$user['name']} を有効化");
        return $this->redirect("/admin/users/{$user['id']}/edit", "{$user['name']} さんを有効にしました。");
    }

    public function unlock(Request $req, array $p): Response
    {
        $repo = new UserRepository($this->pdo);
        $user = $this->found($repo->find($p['id']));
        $repo->unlock((int) $user['id']);
        $this->audit->log('user.unlock', 'user', (int) $user['id'], "{$user['name']} のログインロックを解除");
        return $this->redirect("/admin/users/{$user['id']}/edit", 'ログインのロックを解除しました。');
    }

    /** 管理者がパスワードを再設定する (本人が忘れた場合)。仮パスワードは 1 回だけ画面に表示する */
    public function resetPassword(Request $req, array $p): Response
    {
        $repo = new UserRepository($this->pdo);
        $user = $this->found($repo->find($p['id']));
        $temp = self::temporaryPassword();
        $version = $repo->updatePassword((int) $user['id'], $temp);
        if ((int) $user['id'] === $this->userId()) {
            \App\Core\Auth::login($this->userId(), $version); // 自分の場合はこの端末のログインを続ける
        }
        $repo->unlock((int) $user['id']);
        $this->audit->log('user.password_reset', 'user', (int) $user['id'], "{$user['name']} のパスワードを再設定 (仮パスワードを発行)");
        $_SESSION['_temp_password'] = ['user_id' => (int) $user['id'], 'password' => $temp];
        return $this->redirect("/admin/users/{$user['id']}/edit", '仮パスワードを発行しました。本人に伝え、ログイン後に変更してもらってください。');
    }

    /** 紛らわしい文字 (0/O, 1/l/I) を除いた 12 文字。英字と数字を必ず含む */
    public static function temporaryPassword(): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        $digits = '23456789';
        $all = $letters . $digits;
        $chars = [$letters[random_int(0, strlen($letters) - 1)], $digits[random_int(0, strlen($digits) - 1)]];
        while (count($chars) < 12) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }
        return implode('', $chars);
    }

    /** @param array<string,mixed>|null $existing @return array{0:array<string,mixed>,1:array<string,string>} */
    private function validate(Request $req, ?array $existing): array
    {
        $data = [
            'employee_code' => Validator::ascii($req->post['employee_code'] ?? ''),
            'name' => Validator::text($req->post['name'] ?? ''),
            'name_kana' => mb_convert_kana(Validator::text($req->post['name_kana'] ?? ''), 'KVC', 'UTF-8'),
            'email' => mb_strtolower(Validator::ascii($req->post['email'] ?? '')),
            'role' => Validator::text($req->post['role'] ?? ''),
            'department_id' => Validator::ascii($req->post['department_id'] ?? ''),
            'hire_date' => Validator::ascii($req->post['hire_date'] ?? ''),
        ];
        $v = (new Validator($data))
            ->required('employee_code', '社員番号')
            ->regex('employee_code', '/^[A-Za-z0-9-]{1,20}$/', '社員番号は英数字とハイフン (20 文字以内) で入力してください。')
            ->required('name', '氏名')->maxLength('name', 50, '氏名')
            ->maxLength('name_kana', 50, 'フリガナ')
            ->required('email', 'メールアドレス')->email('email')
            ->in('role', array_keys(Role::options()), '権限')
            ->date('hire_date', '入社日');
        $repo = new UserRepository($this->pdo);
        $exceptId = $existing !== null ? (int) $existing['id'] : null;
        if (!$v->has('employee_code') && $repo->codeExists($data['employee_code'], $exceptId)) {
            $v->add('employee_code', 'この社員番号は既に使われています。');
        }
        if (!$v->has('email') && $repo->emailExists($data['email'], $exceptId)) {
            $v->add('email', 'このメールアドレスは既に使われています。');
        }
        $departments = (new DepartmentRepository($this->pdo))->options();
        if ($data['department_id'] === '') {
            $data['department_id'] = null;
            if ($data['role'] === Role::Approver->value) {
                $v->add('department_id', '承認者は部署を設定してください (自部署の申請を承認します)。');
            }
        } elseif (!isset($departments[(int) $data['department_id']])) {
            $v->add('department_id', '部署の選択が正しくありません。');
        } else {
            $data['department_id'] = (int) $data['department_id'];
        }
        // 最後の管理者の権限を外して、誰も管理できなくなるのを防ぐ
        if ($existing !== null && $existing['role'] === 'admin' && $data['role'] !== 'admin' && (int) $existing['is_active'] === 1 && $repo->countActiveAdmins() <= 1) {
            $v->add('role', '有効な管理者が 1 人だけのため、管理者の権限を外せません。');
        }
        return [$data, $v->errors()];
    }

    /** @param array<string,mixed>|null $user @param array<string,mixed> $values @param array<string,string> $errors */
    private function form(?array $user, array $values, array $errors, int $status = 200): Response
    {
        $temp = null;
        if ($user !== null && isset($_SESSION['_temp_password']) && $_SESSION['_temp_password']['user_id'] === (int) $user['id']) {
            $temp = (string) $_SESSION['_temp_password']['password'];
            unset($_SESSION['_temp_password']); // 1 回だけ表示
        }
        $balance = $user !== null ? (new LeaveService($this->pdo, $this->workplace, $this->audit))->balance((int) $user['id']) : null;
        return $this->view('admin/users/form', [
            'title' => $user === null ? '社員の登録' : '社員の編集',
            'user' => $user,
            'values' => $values,
            'errors' => $errors,
            'departments' => (new DepartmentRepository($this->pdo))->options(),
            'tempPassword' => $temp,
            'balance' => $balance,
            'isSelf' => $user !== null && (int) $user['id'] === $this->userId(),
        ], $status);
    }
}
