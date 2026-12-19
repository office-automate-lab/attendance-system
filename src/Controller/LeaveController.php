<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Repository\DepartmentRepository;
use App\Repository\HolidayRepository;
use App\Repository\LeaveGrantRepository;
use App\Repository\LeaveRequestRepository;
use App\Repository\LeaveTypeRepository;
use App\Repository\UserRepository;
use App\Service\ApprovalPolicy;
use App\Service\LeaveService;
use App\Service\ServiceException;

final class LeaveController extends Controller
{
    /** 申請履歴 + 残日数 */
    public function index(Request $req): Response
    {
        $repo = new LeaveRequestRepository($this->pdo);
        $status = in_array($req->q('status'), ['pending', 'approved', 'rejected', 'cancelled'], true) ? $req->q('status') : '';
        $type = $req->qInt('leave_type_id');
        $year = preg_match('/^20\d{2}$/', $req->q('year')) ? $req->q('year') : '';
        $f = ['user_id' => $this->userId(), 'status' => $status, 'leave_type_id' => $type];
        if ($year !== '') {
            $f += ['from' => "{$year}-01-01", 'to' => "{$year}-12-31"];
        }
        $pager = Paginator::fromRequest($req, $repo->count($f));
        $service = new LeaveService($this->pdo, $this->workplace, $this->audit);
        return $this->view('leaves/index', [
            'title' => '休暇申請・履歴',
            'rows' => $repo->search($f, $pager->perPage, $pager->offset(), 'r.start_date DESC, r.id DESC'),
            'pager' => $pager,
            'filters' => ['status' => $status, 'leave_type_id' => $type, 'year' => $year],
            'types' => (new LeaveTypeRepository($this->pdo))->list(),
            'balance' => $service->balance($this->userId()),
            'today' => $this->today(),
        ]);
    }

    public function create(Request $req): Response
    {
        $date = Validator::isValidDate($req->q('date')) ? $req->q('date') : '';
        return $this->form(['leave_type_id' => '', 'unit' => 'full', 'start_date' => $date, 'end_date' => $date, 'reason' => ''], []);
    }

    public function store(Request $req): Response
    {
        try {
            $id = (new LeaveService($this->pdo, $this->workplace, $this->audit))->apply($this->user(), $req->post);
        } catch (ServiceException $e) {
            if ($e->fields === []) {
                Session::flash('error', $e->getMessage());
            }
            return $this->form($req->post, $e->fields, $e->status);
        }
        return $this->redirect("/leaves/{$id}", '休暇を申請しました。承認されるまでお待ちください。');
    }

    public function show(Request $req, array $p): Response
    {
        $r = $this->found((new LeaveRequestRepository($this->pdo))->find($p['id']));
        $me = $this->user();
        $applicant = $this->found((new UserRepository($this->pdo))->find((int) $r['user_id']));
        if (!ApprovalPolicy::canViewUser($me, $applicant)) {
            throw HttpException::notFound(); // 見られない申請は存在も知らせない
        }
        $isOwner = (int) $r['user_id'] === (int) $me['id'];
        $canCancel = ($isOwner && ($r['status'] === 'pending' || ($r['status'] === 'approved' && $r['start_date'] > $this->today())))
            || (is_admin() && in_array($r['status'], ['pending', 'approved'], true));
        return $this->view('leaves/show', [
            'title' => '休暇申請の詳細',
            'r' => $r,
            'isOwner' => $isOwner,
            'canCancel' => $canCancel,
            'canDecide' => $r['status'] === 'pending' && ApprovalPolicy::canDecide($me, $applicant),
            'usages' => (new LeaveGrantRepository($this->pdo))->usagesForRequest((int) $r['id']),
        ]);
    }

    public function cancel(Request $req, array $p): Response
    {
        try {
            (new LeaveService($this->pdo, $this->workplace, $this->audit))->cancel($this->user(), $p['id']);
        } catch (ServiceException $e) {
            return $this->redirect("/leaves/{$p['id']}", $e->getMessage(), 'error');
        }
        return $this->redirect("/leaves/{$p['id']}", '休暇を取り消しました。');
    }

    /** 休暇カレンダー (データは /api/leaves/calendar から読み込む) */
    public function calendar(Request $req): Response
    {
        return $this->view('leaves/calendar', [
            'title' => '休暇カレンダー',
            'month' => $this->month($req->q('month')),
            'departments' => is_admin() ? (new DepartmentRepository($this->pdo))->options() : [],
            'departmentId' => $req->qInt('department_id'),
        ]);
    }

    /** @param array<string,mixed> $values @param array<string,string> $errors */
    private function form(array $values, array $errors, int $status = 200): Response
    {
        $service = new LeaveService($this->pdo, $this->workplace, $this->audit);
        $today = $this->today();
        $from = (new \DateTimeImmutable($today))->modify('-' . LeaveService::MAX_PAST_DAYS . ' days')->format('Y-m-d');
        $to = (new \DateTimeImmutable($today))->modify('+' . LeaveService::MAX_FUTURE_DAYS . ' days')->format('Y-m-d');
        return $this->view('leaves/form', [
            'title' => '休暇の申請',
            'values' => $values,
            'errors' => $errors,
            'types' => (new LeaveTypeRepository($this->pdo))->list(true),
            'balance' => $service->balance($this->userId()),
            // 画面で日数の目安を出すための会社カレンダー (確定値はサーバーで計算する)
            'calendar' => [
                'weeklyHolidays' => $this->workplace->rules()->weeklyHolidays,
                'holidays' => (new HolidayRepository($this->pdo))->map($from, $to),
            ],
            'minDate' => $from,
            'maxDate' => $to,
        ], $status);
    }
}
