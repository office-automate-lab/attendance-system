<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Clock;
use App\Core\Database;
use App\Domain\AttendanceCalculator;
use App\Domain\Duration;
use App\Repository\AttendanceRepository;
use App\Repository\UserRepository;
use PDO;

/**
 * 打刻と勤怠の計算。
 * 勤務日は「日付の切り替え時刻」(既定 5 時) で区切る。深夜 2 時の退勤は前日の勤務の退勤になる。
 */
final class AttendanceService
{
    public const PUNCHES = [
        'clock_in' => '出勤',
        'break_start' => '休憩開始',
        'break_end' => '休憩終了',
        'clock_out' => '退勤',
    ];

    private AttendanceRepository $records;

    public function __construct(private PDO $pdo, private Workplace $workplace, private AuditLogger $audit)
    {
        $this->records = new AttendanceRepository($pdo);
    }

    /**
     * 画面表示用の打刻状況
     * @return array{status:string, status_label:string, work_date:string, clock_in:?string, clock_out:?string,
     *   break_minutes:int, on_break_since:?string, work_minutes:?int, overtime_minutes:?int, missing_clock_out_date:?string,
     *   actions:list<string>, server_time:string}
     */
    public function state(int $userId): array
    {
        $now = Clock::now();
        $date = $this->workplace->businessDate($now);
        $record = $this->records->findByUserDate($userId, $date);
        $open = $this->records->latestOpenBefore($userId, $date);
        $missing = $open !== null ? (string) $open['work_date'] : null;
        return $this->describe($record, $date, $missing, $now);
    }

    /**
     * 打刻する。二重打刻や順序の誤りは ServiceException (409)。
     * @return array<string,mixed> 打刻後の state()
     */
    public function punch(int $userId, string $type): array
    {
        if (!isset(self::PUNCHES[$type])) {
            throw ServiceException::invalid(['type' => '打刻の種類が正しくありません。']);
        }
        Database::transaction($this->pdo, function () use ($userId, $type): void {
            (new UserRepository($this->pdo))->lock($userId);
            $now = Clock::now();
            $nowStr = $now->format('Y-m-d H:i:s');
            $date = $this->workplace->businessDate($now);
            $record = $this->records->findByUserDate($userId, $date, true);

            switch ($type) {
                case 'clock_in':
                    if ($record !== null) {
                        throw ServiceException::conflict('本日は既に出勤を打刻しています。');
                    }
                    $id = $this->records->insertClockIn($userId, $date, $nowStr);
                    break;
                case 'break_start':
                    $this->requireWorking($record);
                    if ($record['break_started_at'] !== null) {
                        throw ServiceException::conflict('既に休憩中です。');
                    }
                    $id = (int) $record['id'];
                    $this->records->update($id, ['break_started_at' => $nowStr]);
                    break;
                case 'break_end':
                    $this->requireWorking($record);
                    if ($record['break_started_at'] === null) {
                        throw ServiceException::conflict('休憩を開始していません。');
                    }
                    $id = (int) $record['id'];
                    $this->records->update($id, [
                        'break_minutes' => (int) $record['break_minutes'] + $this->breakSoFar($record, $now),
                        'break_started_at' => null,
                    ]);
                    break;
                default: // clock_out
                    $this->requireWorking($record);
                    $id = (int) $record['id'];
                    $break = (int) $record['break_minutes'] + ($record['break_started_at'] !== null ? $this->breakSoFar($record, $now) : 0);
                    $fields = $this->compute($date, (string) $record['clock_in'], $nowStr, $break);
                    $this->records->update($id, $fields + ['clock_out' => $nowStr, 'break_minutes' => $break, 'break_started_at' => null]);
            }
            $this->audit->log('attendance.' . $type, 'attendance', $id, sprintf('%s %s (勤務日 %s)', self::PUNCHES[$type], $now->format('H:i'), $date));
        });
        return $this->state($userId);
    }

    /**
     * 出勤・退勤・休憩から実働などを計算する (打刻と修正の承認で共通)
     * @return array{work_minutes:int, overtime_minutes:int, holiday_work_minutes:int, applied_break_minutes:int}
     */
    public function compute(string $workDate, string $clockIn, string $clockOut, int $breakMinutes): array
    {
        $calc = new AttendanceCalculator($this->workplace->rules());
        try {
            $r = $calc->calculate(
                new \DateTimeImmutable($clockIn),
                new \DateTimeImmutable($clockOut),
                $breakMinutes,
                $this->workplace->calendar()->isHoliday($workDate)
            );
        } catch (\InvalidArgumentException $e) {
            throw ServiceException::conflict($e->getMessage());
        }
        return [
            'work_minutes' => $r->workMinutes,
            'overtime_minutes' => $r->overtimeMinutes,
            'holiday_work_minutes' => $r->holidayWorkMinutes,
            'applied_break_minutes' => $r->appliedBreakMinutes,
        ];
    }

    /** 承認された修正を勤怠に反映する (呼び出し側でトランザクションと社員のロックを取ること) */
    public function applyCorrection(int $userId, string $workDate, string $clockIn, string $clockOut, int $breakMinutes): void
    {
        $fields = $this->compute($workDate, $clockIn, $clockOut, $breakMinutes) + [
            'clock_in' => $clockIn, 'clock_out' => $clockOut, 'break_minutes' => $breakMinutes, 'source' => 'correction',
        ];
        $record = $this->records->findByUserDate($userId, $workDate, true);
        if ($record === null) {
            $this->records->insertFull($userId, $workDate, $fields);
        } else {
            $this->records->update((int) $record['id'], $fields + ['break_started_at' => null]);
        }
    }

    /** @param array<string,mixed>|null $record */
    private function requireWorking(?array $record): void
    {
        if ($record === null || $record['clock_in'] === null) {
            throw ServiceException::conflict('まだ出勤を打刻していません。');
        }
        if ($record['clock_out'] !== null) {
            throw ServiceException::conflict('本日は既に退勤を打刻しています。訂正する場合は勤怠修正を申請してください。');
        }
    }

    /** @param array<string,mixed> $record */
    private function breakSoFar(array $record, \DateTimeImmutable $now): int
    {
        return max(0, AttendanceCalculator::minutesBetween(new \DateTimeImmutable((string) $record['break_started_at']), $now));
    }

    /** @param array<string,mixed>|null $r @return array<string,mixed> */
    private function describe(?array $r, string $date, ?string $missing, \DateTimeImmutable $now): array
    {
        if ($r === null || $r['clock_in'] === null) {
            $status = 'not_started';
            $actions = ['clock_in'];
        } elseif ($r['clock_out'] !== null) {
            $status = 'finished';
            $actions = [];
        } elseif ($r['break_started_at'] !== null) {
            $status = 'on_break';
            $actions = ['break_end', 'clock_out'];
        } else {
            $status = 'working';
            $actions = ['break_start', 'clock_out'];
        }
        $labels = ['not_started' => '未出勤', 'working' => '勤務中', 'on_break' => '休憩中', 'finished' => '退勤済み'];
        $workSoFar = null;
        if ($status === 'working' || $status === 'on_break') {
            $running = $r['break_started_at'] !== null ? $this->breakSoFar($r, $now) : 0;
            $workSoFar = max(0, AttendanceCalculator::minutesBetween(new \DateTimeImmutable((string) $r['clock_in']), $now)
                - (int) $r['break_minutes'] - $running);
        }
        return [
            'status' => $status,
            'status_label' => $labels[$status],
            'work_date' => $date,
            'clock_in' => $r !== null && $r['clock_in'] !== null ? (string) $r['clock_in'] : null,
            'clock_out' => $r !== null && $r['clock_out'] !== null ? (string) $r['clock_out'] : null,
            'break_minutes' => $r !== null ? (int) $r['break_minutes'] : 0,
            'on_break_since' => $r !== null && $r['break_started_at'] !== null ? (string) $r['break_started_at'] : null,
            'work_minutes' => $status === 'finished' ? (int) $r['work_minutes'] : $workSoFar,
            'work_label' => $status === 'finished' ? Duration::format((int) $r['work_minutes']) : ($workSoFar !== null ? Duration::format($workSoFar) : null),
            'overtime_minutes' => $status === 'finished' ? (int) $r['overtime_minutes'] : null,
            'missing_clock_out_date' => $missing,
            'actions' => $actions,
            'server_time' => $now->format('Y-m-d H:i:s'),
        ];
    }
}
