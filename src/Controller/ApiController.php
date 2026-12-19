<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Domain\LeaveUnit;
use App\Domain\Role;
use App\Repository\CorrectionRepository;
use App\Repository\HolidayRepository;
use App\Repository\LeaveRequestRepository;
use App\Service\ApprovalPolicy;
use App\Service\AttendanceService;
use App\Service\CorrectionService;
use App\Service\DashboardService;
use App\Service\LeaveService;
use App\Service\ServiceException;

/**
 * JSON API。認証はセッション、POST は X-CSRF-Token ヘッダー。
 * 権限はルーター (App::routes の roles) とここでのデータ単位の確認の二重で行う。
 * エラーは {"ok": false, "error": {"code", "message", "fields"?}} (App::handle で変換)。
 */
final class ApiController extends Controller
{
    public function me(Request $req): Response
    {
        $u = $this->user();
        $role = Role::from((string) $u['role']);
        return Response::json(['ok' => true, 'data' => [
            'id' => (int) $u['id'], 'name' => $u['name'], 'employee_code' => $u['employee_code'],
            'role' => $role->value, 'role_label' => $role->label(),
            'department' => $u['department_name'], 'can_approve' => $role->canApprove(),
        ]]);
    }

    public function attendanceToday(Request $req): Response
    {
        return Response::json(['ok' => true, 'data' => $this->attendance()->state($this->userId())]);
    }

    public function punch(Request $req): Response
    {
        $type = $req->input('type');
        $state = $this->attendance()->punch($this->userId(), $type);
        $label = AttendanceService::PUNCHES[$type];
        return Response::json(['ok' => true, 'message' => "{$label}を打刻しました (" . date('H:i', (int) strtotime($state['server_time'])) . ')。', 'data' => $state]);
    }

    /** 休暇カレンダー: 月の日付・休日と、範囲内の申請中・承認済みの休暇 */
    public function calendar(Request $req): Response
    {
        $ym = $this->month($req->q('month'));
        [$from, $to] = self::monthRange($ym);
        $dept = ApprovalPolicy::departmentScope($this->user(), $req->qInt('department_id'));
        $f = $dept !== null ? ['department_id' => $dept] : [];
        $events = array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'user_name' => $r['user_name'],
            'department' => $r['department_name'],
            'type' => $r['type_name'],
            'category' => $r['category'],
            'start' => $r['start_date'],
            'end' => $r['end_date'],
            'unit' => $r['unit'],
            'unit_label' => LeaveUnit::from((string) $r['unit'])->label(),
            'status' => $r['status'],
            'mine' => (int) $r['user_id'] === $this->userId(),
        ], (new LeaveRequestRepository($this->pdo))->inPeriod($from, $to, $f));
        return Response::json(['ok' => true, 'data' => [
            'month' => $ym,
            'prev' => self::shiftMonth($ym, -1),
            'next' => self::shiftMonth($ym, 1),
            'today' => $this->today(),
            'weekly_holidays' => $this->workplace->rules()->weeklyHolidays,
            'holidays' => (new HolidayRepository($this->pdo))->map($from, $to),
            'events' => $events,
        ]]);
    }

    public function overtime(Request $req): Response
    {
        return Response::json(['ok' => true, 'data' => (new DashboardService($this->pdo, $this->workplace))->overtimeSeries($this->user())]);
    }

    public function departmentLeaves(Request $req): Response
    {
        $year = preg_match('/^20\d{2}$/', $req->q('year')) ? (int) $req->q('year') : (int) substr($this->today(), 0, 4);
        return Response::json(['ok' => true, 'data' => [
            'year' => $year,
            'departments' => (new DashboardService($this->pdo, $this->workplace))->departmentLeaves($year),
        ]]);
    }

    /** 承認待ち (自分が承認できる範囲) */
    public function approvals(Request $req): Response
    {
        $scope = ApprovalPolicy::approvalScope($this->user()) + ['status' => 'pending'];
        $leaves = array_map(static fn (array $r) => [
            'id' => (int) $r['id'], 'user_name' => $r['user_name'], 'department' => $r['department_name'], 'type' => $r['type_name'],
            'start' => $r['start_date'], 'end' => $r['end_date'], 'unit' => $r['unit'], 'days' => (float) $r['days'],
            'reason' => $r['reason'], 'created_at' => $r['created_at'],
        ], (new LeaveRequestRepository($this->pdo))->search($scope, 200, 0, 'r.start_date, r.id'));
        $corrections = array_map(static fn (array $r) => [
            'id' => (int) $r['id'], 'user_name' => $r['user_name'], 'department' => $r['department_name'], 'work_date' => $r['work_date'],
            'clock_in' => $r['clock_in'], 'clock_out' => $r['clock_out'], 'break_minutes' => (int) $r['break_minutes'],
            'before_clock_in' => $r['before_clock_in'], 'before_clock_out' => $r['before_clock_out'],
            'reason' => $r['reason'], 'created_at' => $r['created_at'],
        ], (new CorrectionRepository($this->pdo))->search($scope, 200, 0, 'c.work_date, c.id'));
        return Response::json(['ok' => true, 'data' => ['leaves' => $leaves, 'corrections' => $corrections]]);
    }

    public function approveLeave(Request $req, array $p): Response
    {
        $this->leaves()->approve($this->user(), $p['id'], $req->input('comment'));
        return $this->decided('休暇を承認しました。', $p['id']);
    }

    public function rejectLeave(Request $req, array $p): Response
    {
        $this->leaves()->reject($this->user(), $p['id'], $req->input('comment'));
        return $this->decided('休暇を却下しました。', $p['id']);
    }

    public function approveCorrection(Request $req, array $p): Response
    {
        $this->corrections()->approve($this->user(), $p['id'], $req->input('comment'));
        return $this->decided('勤怠修正を承認し、勤怠に反映しました。', $p['id']);
    }

    public function rejectCorrection(Request $req, array $p): Response
    {
        $this->corrections()->reject($this->user(), $p['id'], $req->input('comment'));
        return $this->decided('勤怠修正を却下しました。', $p['id']);
    }

    private function decided(string $message, int $id): Response
    {
        $counts = (new DashboardService($this->pdo, $this->workplace))->pendingApprovals($this->user());
        return Response::json(['ok' => true, 'message' => $message, 'data' => ['id' => $id, 'pending' => $counts]]);
    }

    private function attendance(): AttendanceService
    {
        return new AttendanceService($this->pdo, $this->workplace, $this->audit);
    }

    private function leaves(): LeaveService
    {
        return new LeaveService($this->pdo, $this->workplace, $this->audit);
    }

    private function corrections(): CorrectionService
    {
        return new CorrectionService($this->pdo, $this->workplace, $this->audit);
    }
}
