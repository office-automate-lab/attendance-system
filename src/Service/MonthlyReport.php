<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Validator;
use App\Domain\LeaveCategory;
use App\Domain\LeaveUnit;
use App\Repository\AttendanceRepository;
use App\Repository\CorrectionRepository;
use App\Repository\LeaveRequestRepository;
use PDO;

/** 月別勤務実績 (日ごとの勤怠・休暇と月の合計) */
final class MonthlyReport
{
    public function __construct(private PDO $pdo, private Workplace $workplace)
    {
    }

    /**
     * @param array<string,mixed> $user
     * @return array{month:string, days:list<array<string,mixed>>, totals:array<string,float|int>}
     */
    public function build(array $user, string $ym): array
    {
        if (!Validator::isValidMonth($ym)) {
            throw new \InvalidArgumentException('月の形式が正しくありません。');
        }
        $userId = (int) $user['id'];
        $from = $ym . '-01';
        $to = date('Y-m-t', (int) strtotime($from));
        $today = $this->workplace->businessDate();
        $calendar = $this->workplace->calendar();
        $records = (new AttendanceRepository($this->pdo))->forUserBetween($userId, $from, $to);
        $pending = (new CorrectionRepository($this->pdo))->pendingDates($userId, $from, $to);
        $leaves = (new LeaveRequestRepository($this->pdo))->inPeriod($from, $to, ['user_id' => $userId]);

        $totals = [
            'scheduled_days' => 0, 'days_worked' => 0, 'work_minutes' => 0, 'overtime_minutes' => 0, 'holiday_work_minutes' => 0,
            'paid_days' => 0.0, 'special_days' => 0.0, 'absence_days' => 0.0, 'missing' => 0,
        ];
        $days = [];
        $d = new \DateTimeImmutable($from);
        $last = new \DateTimeImmutable($to);
        while ($d <= $last) {
            $date = $d->format('Y-m-d');
            $holiday = $calendar->isHoliday($date);
            $r = $records[$date] ?? null;
            $dayLeaves = [];
            foreach ($leaves as $l) {
                if ($l['start_date'] <= $date && $l['end_date'] >= $date && !$holiday) {
                    $dayLeaves[] = [
                        'id' => (int) $l['id'], 'type_name' => (string) $l['type_name'], 'category' => (string) $l['category'],
                        'unit' => (string) $l['unit'], 'unit_label' => LeaveUnit::from((string) $l['unit'])->label(), 'status' => (string) $l['status'],
                    ];
                    if ($l['status'] === 'approved') {
                        $amount = LeaveUnit::from((string) $l['unit'])->isHalf() ? 0.5 : 1.0;
                        $key = match (LeaveCategory::from((string) $l['category'])) {
                            LeaveCategory::Paid => 'paid_days', LeaveCategory::Special => 'special_days', LeaveCategory::Absence => 'absence_days',
                        };
                        $totals[$key] += $amount;
                    }
                }
            }
            $missing = $r !== null && $r['clock_in'] !== null && $r['clock_out'] === null && $date < $today;
            if (!$holiday) {
                $totals['scheduled_days']++;
            }
            if ($r !== null && $r['clock_in'] !== null) {
                $totals['days_worked']++;
                $totals['work_minutes'] += (int) $r['work_minutes'];
                $totals['overtime_minutes'] += (int) $r['overtime_minutes'];
                $totals['holiday_work_minutes'] += (int) $r['holiday_work_minutes'];
            }
            if ($missing) {
                $totals['missing']++;
            }
            $days[] = [
                'date' => $date, 'dow' => (int) $d->format('w'), 'is_holiday' => $holiday,
                'holiday_name' => $calendar->holidayName($date), 'record' => $r, 'leaves' => $dayLeaves,
                'correction_pending' => isset($pending[$date]), 'missing_clock_out' => $missing,
                'is_future' => $date > $today, 'is_today' => $date === $today,
            ];
            $d = $d->modify('+1 day');
        }
        return ['month' => $ym, 'days' => $days, 'totals' => $totals];
    }
}
