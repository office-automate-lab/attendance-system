<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Csv;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Domain\Duration;
use App\Repository\AttendanceRepository;
use App\Repository\UserRepository;
use App\Service\ApprovalPolicy;
use App\Service\AttendanceService;
use App\Service\MonthlyReport;

final class AttendanceController extends Controller
{
    /** 打刻画面 */
    public function index(Request $req): Response
    {
        $user = $this->user();
        $state = (new AttendanceService($this->pdo, $this->workplace, $this->audit))->state((int) $user['id']);
        $week = (new AttendanceRepository($this->pdo))->forUserBetween(
            (int) $user['id'],
            (new \DateTimeImmutable($this->today()))->modify('-6 days')->format('Y-m-d'),
            $this->today()
        );
        return $this->view('attendance/index', [
            'title' => '打刻',
            'state' => $state,
            'recent' => array_reverse($week, true),
            'workStart' => $this->workplace->setting('work_start', '09:00'),
            'workEnd' => $this->workplace->setting('work_end', '18:00'),
        ]);
    }

    /** 月別勤務実績 (自分。承認者・管理者は範囲内の社員も) */
    public function monthly(Request $req): Response
    {
        $target = $this->target($req);
        $ym = $this->month($req->q('month'));
        $report = (new MonthlyReport($this->pdo, $this->workplace))->build($target, $ym);
        return $this->view('attendance/monthly', [
            'title' => '月別勤務実績',
            'target' => $target,
            'isSelf' => (int) $target['id'] === $this->userId(),
            'report' => $report,
            'month' => $ym,
            'prev' => self::shiftMonth($ym, -1),
            'next' => self::shiftMonth($ym, 1),
            'alertMinutes' => $this->workplace->rules()->overtimeAlertMinutes,
        ]);
    }

    public function export(Request $req): Response
    {
        $target = $this->target($req);
        $ym = $this->month($req->q('month'));
        $report = (new MonthlyReport($this->pdo, $this->workplace))->build($target, $ym);
        $rows = [];
        foreach ($report['days'] as $d) {
            $r = $d['record'];
            $leaves = implode(' / ', array_map(
                static fn (array $l) => $l['type_name'] . ($l['unit'] !== 'full' ? "({$l['unit_label']})" : '') . ($l['status'] === 'pending' ? '[申請中]' : ''),
                $d['leaves']
            ));
            $notes = [];
            if ($d['missing_clock_out']) {
                $notes[] = '退勤打刻なし';
            }
            if ($d['correction_pending']) {
                $notes[] = '修正申請中';
            }
            if ($r !== null && $r['source'] === 'correction') {
                $notes[] = '修正済み';
            }
            $rows[] = [
                $d['date'], WEEKDAYS[$d['dow']], $d['is_holiday'] ? '休日' . ($d['holiday_name'] ? "({$d['holiday_name']})" : '') : '平日',
                clock($r['clock_in'] ?? null, $d['date']), clock($r['clock_out'] ?? null, $d['date']),
                $r !== null && $r['clock_out'] !== null ? (string) $r['applied_break_minutes'] : '',
                $r !== null && $r['clock_out'] !== null ? Duration::hours((int) $r['work_minutes']) : '',
                $r !== null && $r['clock_out'] !== null ? Duration::hours((int) $r['overtime_minutes']) : '',
                $r !== null && $r['clock_out'] !== null ? Duration::hours((int) $r['holiday_work_minutes']) : '',
                $leaves, implode(' / ', $notes),
            ];
        }
        $t = $report['totals'];
        $rows[] = ['合計', '', "出勤 {$t['days_worked']} 日", '', '', '', Duration::hours((int) $t['work_minutes']),
            Duration::hours((int) $t['overtime_minutes']), Duration::hours((int) $t['holiday_work_minutes']),
            sprintf('有給 %s 日 / 特別 %s 日 / 欠勤 %s 日', days($t['paid_days']), days($t['special_days']), days($t['absence_days'])), ''];
        $csv = Csv::build(['日付', '曜日', '区分', '出勤', '退勤', '休憩(分)', '実働(時間)', '残業(時間)', '休日労働(時間)', '休暇', '備考'], $rows);
        $this->audit->log('export.csv', 'attendance', (int) $target['id'], "月別勤務実績 {$target['name']} {$ym}");
        return Response::download($csv, 'text/csv; charset=UTF-8', "勤務実績_{$target['employee_code']}_{$ym}.csv");
    }

    /** 表示する社員 (user_id 指定時は閲覧権限を確認) @return array<string,mixed> */
    private function target(Request $req): array
    {
        $me = $this->user();
        $id = $req->qInt('user_id');
        if ($id === null || $id === (int) $me['id']) {
            return $me;
        }
        $target = $this->found((new UserRepository($this->pdo))->find($id));
        if (!ApprovalPolicy::canViewUser($me, $target)) {
            throw HttpException::forbidden('この社員の勤務実績を見る権限がありません。');
        }
        return $target;
    }
}
