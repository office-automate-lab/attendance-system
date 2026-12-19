<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Domain\LeaveUnit;
use App\Domain\Role;
use App\Repository\AttendanceRepository;
use App\Repository\CorrectionRepository;
use App\Repository\DepartmentRepository;
use App\Repository\LeaveRequestRepository;
use App\Repository\UserRepository;
use PDO;

/** ダッシュボードの集計 (表示する範囲は権限で変える: 管理者 = 全社、それ以外 = 自部署) */
final class DashboardService
{
    public function __construct(private PDO $pdo, private Workplace $workplace)
    {
    }

    /**
     * 本日の出勤状況
     * @param array<string,mixed> $actor
     * @return array{date:string, is_holiday:bool, holiday_name:?string, scope_label:string,
     *   counts:array<string,int>, members:list<array<string,mixed>>}
     */
    public function todayStatus(array $actor): array
    {
        $date = $this->workplace->businessDate();
        $isAdmin = (string) $actor['role'] === Role::Admin->value;
        $deptId = $isAdmin ? null : (int) ($actor['department_id'] ?? 0);
        $members = (new UserRepository($this->pdo))->active($deptId);
        $records = (new AttendanceRepository($this->pdo))->byDate($date);
        $leaves = [];
        foreach ((new LeaveRequestRepository($this->pdo))->inPeriod($date, $date, $deptId !== null ? ['department_id' => $deptId] : []) as $l) {
            if ($l['status'] === 'approved') {
                $leaves[(int) $l['user_id']][] = $l['type_name'] . (LeaveUnit::from((string) $l['unit'])->isHalf() ? ' (' . LeaveUnit::from((string) $l['unit'])->label() . ')' : '');
            }
        }
        $counts = ['working' => 0, 'on_break' => 0, 'finished' => 0, 'leave' => 0, 'not_started' => 0];
        $list = [];
        foreach ($members as $m) {
            $id = (int) $m['id'];
            $r = $records[$id] ?? null;
            if ($r !== null && $r['clock_in'] !== null) {
                $status = $r['clock_out'] !== null ? 'finished' : ($r['break_started_at'] !== null ? 'on_break' : 'working');
            } elseif (isset($leaves[$id])) {
                $status = 'leave';
            } else {
                $status = 'not_started';
            }
            $counts[$status]++;
            $list[] = [
                'id' => $id, 'name' => $m['name'], 'department_name' => $m['department_name'], 'status' => $status,
                'clock_in' => $r['clock_in'] ?? null, 'clock_out' => $r['clock_out'] ?? null,
                'leave' => isset($leaves[$id]) ? implode('、', $leaves[$id]) : null,
            ];
        }
        $calendar = $this->workplace->calendar();
        $deptName = $isAdmin ? '全社' : (string) ($actor['department_name'] ?? '所属なし');
        return [
            'date' => $date, 'is_holiday' => $calendar->isHoliday($date), 'holiday_name' => $calendar->holidayName($date),
            'scope_label' => $deptName, 'counts' => $counts, 'members' => $list,
        ];
    }

    /** 承認待ちの件数 @param array<string,mixed> $actor @return array{leaves:int, corrections:int} */
    public function pendingApprovals(array $actor): array
    {
        $scope = ApprovalPolicy::approvalScope($actor) + ['status' => 'pending'];
        return [
            'leaves' => (new LeaveRequestRepository($this->pdo))->count($scope),
            'corrections' => (new CorrectionRepository($this->pdo))->count($scope),
        ];
    }

    /** 自分の申請中の件数 @return array{leaves:int, corrections:int} */
    public function myPending(int $userId): array
    {
        return [
            'leaves' => (new LeaveRequestRepository($this->pdo))->count(['user_id' => $userId, 'status' => 'pending']),
            'corrections' => (new CorrectionRepository($this->pdo))->count(['user_id' => $userId, 'status' => 'pending']),
        ];
    }

    /**
     * 月別残業時間 (直近 n か月)。本人の残業と、承認者・管理者には範囲内の 1 人あたり平均も返す。
     * @param array<string,mixed> $actor
     * @return array{labels:list<string>, months:list<string>, mine:list<float>, average:?list<float>, average_label:?string, alert_hours:float}
     */
    public function overtimeSeries(array $actor, int $months = 6): array
    {
        $end = substr($this->workplace->businessDate(), 0, 7);
        $keys = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $keys[] = (new \DateTimeImmutable($end . '-01'))->modify("-{$i} month")->format('Y-m');
        }
        $from = $keys[0] . '-01';
        $to = date('Y-m-t', (int) strtotime($end . '-01'));
        $repo = new AttendanceRepository($this->pdo);
        $mine = $repo->monthlyOvertime([(int) $actor['id']], $from, $to);
        $toHours = static fn (array $map, int $div = 1) => array_map(static fn (string $k) => round(($map[$k] ?? 0) / 60 / max(1, $div), 1), $keys);

        $average = null;
        $label = null;
        $role = Role::tryFrom((string) $actor['role']);
        if ($role !== null && $role->canApprove()) {
            $deptId = $role === Role::Admin ? null : (int) ($actor['department_id'] ?? 0);
            $ids = array_map(static fn (array $u) => (int) $u['id'], (new UserRepository($this->pdo))->active($deptId));
            $average = $toHours($repo->monthlyOvertime($ids, $from, $to), count($ids));
            $label = $role === Role::Admin ? '全社平均 (1 人あたり)' : '部署平均 (1 人あたり)';
        }
        return [
            'months' => $keys,
            'labels' => array_map(static fn (string $k) => (int) substr($k, 5, 2) . '月', $keys),
            'mine' => $toHours($mine),
            'average' => $average,
            'average_label' => $label,
            'alert_hours' => round($this->workplace->rules()->overtimeAlertMinutes / 60, 1),
        ];
    }

    /**
     * 部署別の休暇取得状況 (承認済み、開始日がその年のもの)。人数で割った 1 人あたりの日数も返す。
     * @return list<array{department:string, headcount:int, paid:float, special:float, absence:float, paid_per_person:float}>
     */
    public function departmentLeaves(int $year): array
    {
        $stats = (new LeaveRequestRepository($this->pdo))->takenByDepartment(sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year));
        $out = [];
        foreach ((new DepartmentRepository($this->pdo))->list(true) as $d) {
            $row = ['department' => (string) $d['name'], 'headcount' => (int) $d['member_count'], 'paid' => 0.0, 'special' => 0.0, 'absence' => 0.0];
            foreach ($stats as $s) {
                if ($s['department_id'] === (int) $d['id']) {
                    $row[$s['category']] += $s['days'];
                }
            }
            $row['paid_per_person'] = $row['headcount'] > 0 ? round($row['paid'] / $row['headcount'], 1) : 0.0;
            $out[] = $row;
        }
        return $out;
    }
}
