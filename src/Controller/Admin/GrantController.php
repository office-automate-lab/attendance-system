<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Repository\DepartmentRepository;
use App\Repository\GrantRuleRepository;
use App\Repository\LeaveGrantRepository;
use App\Repository\LeaveRequestRepository;
use App\Repository\UserRepository;
use App\Service\GrantService;
use App\Service\LeaveService;
use App\Service\ServiceException;

/** 有給休暇の付与 (付与ルール・一括付与・個別付与・社員ごとの残日数) */
final class GrantController extends Controller
{
    public function index(Request $req): Response
    {
        return $this->page($req, [], []);
    }

    public function show(Request $req, array $p): Response
    {
        $user = $this->found((new UserRepository($this->pdo))->find($p['id']));
        $service = new LeaveService($this->pdo, $this->workplace, $this->audit);
        return $this->view('admin/grants/show', [
            'title' => '有給休暇の付与履歴',
            'target' => $user,
            'balance' => $service->balance((int) $user['id']),
            'taken' => (new LeaveRequestRepository($this->pdo))->search(['user_id' => (int) $user['id'], 'status' => 'approved'], 50, 0, 'r.start_date DESC'),
            'today' => $this->today(),
        ]);
    }

    public function run(Request $req): Response
    {
        $asOf = Validator::ascii($req->post['as_of'] ?? '');
        try {
            $made = (new GrantService($this->pdo, $this->workplace, $this->audit))->runAuto($this->user(), $asOf);
        } catch (ServiceException $e) {
            return $this->redirect('/admin/leave-grants', $e->fields['as_of'] ?? $e->getMessage(), 'error');
        }
        if ($made === []) {
            return $this->redirect('/admin/leave-grants', "基準日 {$asOf} までに付与する対象はありませんでした (付与済みの段階は二重に付与しません)。", 'info');
        }
        $_SESSION['_grant_result'] = array_slice($made, 0, 100);
        return $this->redirect('/admin/leave-grants', count($made) . ' 件の有給休暇を付与しました。');
    }

    public function manual(Request $req): Response
    {
        try {
            (new GrantService($this->pdo, $this->workplace, $this->audit))->manual($this->user(), $req->post);
        } catch (ServiceException $e) {
            Session::flash('error', '個別付与の入力内容を確認してください。');
            return $this->page($req, $e->fields, $req->post, 422);
        }
        return $this->redirect('/admin/leave-grants', '有給休暇を個別に付与しました。');
    }

    public function rules(Request $req): Response
    {
        $months = $req->inputArray('months');
        $daysList = $req->inputArray('days');
        $rules = [];
        $error = null;
        foreach ($months as $i => $m) {
            $m = Validator::ascii($m);
            $d = Validator::ascii($daysList[$i] ?? '');
            if ($m === '' && $d === '') {
                continue;
            }
            if (!preg_match('/^\d{1,3}$/', $m) || (int) $m > 600) {
                $error = '勤続月数は 0〜600 の整数で入力してください。';
                break;
            }
            if (!preg_match('/^\d{1,2}(\.[05])?$/', $d) || (float) $d <= 0 || (float) $d > 40) {
                $error = '付与日数は 0.5〜40 日 (0.5 日単位) で入力してください。';
                break;
            }
            if (isset($rules[(int) $m])) {
                $error = "勤続 {$m} か月が重複しています。";
                break;
            }
            $rules[(int) $m] = (float) $d;
        }
        $expiry = Validator::ascii($req->post['expiry_months'] ?? '');
        if ($error === null && (!preg_match('/^\d{1,3}$/', $expiry) || (int) $expiry < 1 || (int) $expiry > 120)) {
            $error = '有効期限は 1〜120 か月で入力してください。';
        }
        if ($error === null && $rules === []) {
            $error = '付与ルールを 1 行以上入力してください。';
        }
        if ($error !== null) {
            return $this->redirect('/admin/leave-grants', $error, 'error');
        }
        ksort($rules);
        \App\Core\Database::transaction($this->pdo, function () use ($rules, $expiry): void {
            (new GrantRuleRepository($this->pdo))->replace($rules);
            (new \App\Repository\SettingRepository($this->pdo))->save(['paid_leave_expiry_months' => (string) (int) $expiry]);
            $summary = implode('、', array_map(static fn ($m, $d) => "{$m}か月:" . days($d) . '日', array_keys($rules), $rules));
            $this->audit->log('grant_rules.update', 'settings', null, "付与ルールを変更 ({$summary} / 有効期限 {$expiry} か月)");
        });
        return $this->redirect('/admin/leave-grants', '付与ルールを保存しました。次回の一括付与から使われます (付与済みの日数は変わりません)。');
    }

    /** @param array<string,string> $errors @param array<string,mixed> $values */
    private function page(Request $req, array $errors, array $values, int $status = 200): Response
    {
        $dept = $req->qInt('department_id');
        $keyword = mb_substr($req->q('keyword'), 0, 50);
        $users = (new UserRepository($this->pdo))->active($dept);
        if ($keyword !== '') {
            $users = array_values(array_filter($users, static fn ($u) => str_contains((string) $u['name'], $keyword) || str_contains((string) $u['employee_code'], $keyword)));
        }
        $result = $_SESSION['_grant_result'] ?? null;
        unset($_SESSION['_grant_result']);
        return $this->view('admin/grants/index', [
            'title' => '有給休暇の付与',
            'users' => $users,
            'allUsers' => (new UserRepository($this->pdo))->active(),
            'balances' => (new LeaveGrantRepository($this->pdo))->balances($this->today()),
            'rules' => (new GrantRuleRepository($this->pdo))->map(),
            'expiryMonths' => $this->workplace->rules()->paidLeaveExpiryMonths,
            'departments' => (new DepartmentRepository($this->pdo))->options(),
            'filters' => ['department_id' => $dept, 'keyword' => $keyword],
            'errors' => $errors,
            'values' => $values + ['user_id' => '', 'days' => '', 'grant_date' => $this->today(), 'note' => ''],
            'today' => $this->today(),
            'result' => is_array($result) ? $result : null,
        ], $status);
    }
}
