<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Csv;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Domain\Duration;
use App\Domain\LeaveUnit;
use App\Domain\RequestStatus;
use App\Repository\AttendanceRepository;
use App\Repository\DepartmentRepository;
use App\Repository\LeaveRequestRepository;
use App\Repository\LeaveTypeRepository;
use App\Service\ApprovalPolicy;

/** 勤怠一覧・休暇一覧 (承認者は自部署、管理者は全社) */
final class ReportController extends Controller
{
    public function attendance(Request $req): Response
    {
        [$ym, $f] = $this->attendanceFilters($req);
        [$from, $to] = self::monthRange($ym);
        $repo = new AttendanceRepository($this->pdo);
        $pager = Paginator::fromRequest($req, $repo->countUsers($f), 30);
        $rows = $repo->summaryByUser($from, $to, $f, $pager->perPage, $pager->offset());
        return $this->view('reports/attendance', [
            'title' => '勤怠一覧',
            'rows' => $rows,
            'leaves' => (new LeaveRequestRepository($this->pdo))->takenByUser($from, $to),
            'pager' => $pager,
            'month' => $ym,
            'filters' => $f,
            'query' => ['month' => $ym, 'department_id' => $f['department_id'], 'keyword' => $f['keyword']],
            'departments' => is_admin() ? (new DepartmentRepository($this->pdo))->options() : [],
            'alertMinutes' => $this->workplace->rules()->overtimeAlertMinutes,
            'scheduledDays' => count($this->workplace->calendar()->workingDays($from, $to)),
        ]);
    }

    public function attendanceExport(Request $req): Response
    {
        [$ym, $f] = $this->attendanceFilters($req);
        [$from, $to] = self::monthRange($ym);
        $rows = (new AttendanceRepository($this->pdo))->summaryByUser($from, $to, $f);
        $leaves = (new LeaveRequestRepository($this->pdo))->takenByUser($from, $to);
        $out = [];
        foreach ($rows as $r) {
            $l = $leaves[(int) $r['id']] ?? [];
            $out[] = [
                $ym, $r['employee_code'], $r['name'], $r['department_name'] ?? '', $r['days_worked'],
                Duration::hours((int) $r['work_minutes']), Duration::hours((int) $r['overtime_minutes']),
                Duration::hours((int) $r['holiday_work_minutes']), days($l['paid'] ?? 0), days($l['special'] ?? 0),
                days($l['absence'] ?? 0), $r['missing_clock_out'],
            ];
        }
        $csv = Csv::build(['対象月', '社員番号', '氏名', '部署', '出勤日数', '実働(時間)', '残業(時間)', '休日労働(時間)',
            '有給(日)', '特別休暇(日)', '欠勤(日)', '退勤打刻漏れ(件)'], $out);
        $this->audit->log('export.csv', 'attendance', null, "勤怠一覧 {$ym} (" . count($out) . ' 人)');
        return Response::download($csv, 'text/csv; charset=UTF-8', "勤怠一覧_{$ym}.csv");
    }

    public function leaves(Request $req): Response
    {
        $f = $this->leaveFilters($req);
        $repo = new LeaveRequestRepository($this->pdo);
        $pager = Paginator::fromRequest($req, $repo->count($f), 30);
        return $this->view('reports/leaves', [
            'title' => '休暇一覧',
            'rows' => $repo->search($f, $pager->perPage, $pager->offset(), 'r.start_date DESC, r.id DESC'),
            'pager' => $pager,
            'filters' => $f,
            'query' => array_intersect_key($f, array_flip(['from', 'to', 'department_id', 'leave_type_id', 'status', 'keyword'])),
            'departments' => is_admin() ? (new DepartmentRepository($this->pdo))->options() : [],
            'types' => (new LeaveTypeRepository($this->pdo))->list(),
        ]);
    }

    public function leavesExport(Request $req): Response
    {
        $f = $this->leaveFilters($req);
        $rows = (new LeaveRequestRepository($this->pdo))->search($f, 5000, 0, 'r.start_date, r.id');
        $out = array_map(static fn (array $r) => [
            $r['id'], $r['employee_code'], $r['user_name'], $r['department_name'] ?? '', $r['type_name'],
            $r['start_date'], $r['end_date'], LeaveUnit::from((string) $r['unit'])->label(), days($r['days']),
            RequestStatus::from((string) $r['status'])->label(), $r['reason'], $r['approver_name'] ?? '',
            $r['decided_at'] ?? '', $r['decision_comment'], $r['created_at'],
        ], $rows);
        $csv = Csv::build(['申請番号', '社員番号', '氏名', '部署', '種類', '開始日', '終了日', '単位', '日数', '状態', '理由',
            '承認者', '処理日時', 'コメント', '申請日時'], $out);
        $this->audit->log('export.csv', 'leave', null, "休暇一覧 {$f['from']}〜{$f['to']} (" . count($out) . ' 件)');
        return Response::download($csv, 'text/csv; charset=UTF-8', "休暇一覧_{$f['from']}_{$f['to']}.csv");
    }

    /** @return array{0:string, 1:array{department_id:?int, keyword:string}} */
    private function attendanceFilters(Request $req): array
    {
        $dept = ApprovalPolicy::departmentScope($this->user(), $req->qInt('department_id'));
        return [$this->month($req->q('month')), ['department_id' => $dept, 'keyword' => mb_substr($req->q('keyword'), 0, 50)]];
    }

    /** @return array<string,mixed> */
    private function leaveFilters(Request $req): array
    {
        $today = $this->today();
        $from = Validator::isValidDate($req->q('from')) ? $req->q('from') : substr($today, 0, 7) . '-01';
        $to = Validator::isValidDate($req->q('to')) ? $req->q('to') : date('Y-m-t', (int) strtotime($from));
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        $status = in_array($req->q('status'), ['pending', 'approved', 'rejected', 'cancelled'], true) ? $req->q('status') : '';
        return [
            'from' => $from, 'to' => $to,
            'department_id' => ApprovalPolicy::departmentScope($this->user(), $req->qInt('department_id')),
            'leave_type_id' => $req->qInt('leave_type_id'),
            'status' => $status,
            'keyword' => mb_substr($req->q('keyword'), 0, 50),
        ];
    }
}
