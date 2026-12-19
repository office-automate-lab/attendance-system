<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Repository\AttendanceRepository;

final class AttendanceFlowTest extends DatabaseTestCase
{
    private function punchAt(string $datetime, string $type, string $who = 'employee'): array
    {
        Clock::freeze($datetime);
        $this->login($who);
        return $this->attendance()->punch((int) $this->u[$who]['id'], $type);
    }

    public function testFullDay(): void
    {
        $s = $this->punchAt('2026-06-10 08:55:30', 'clock_in');
        self::assertSame('working', $s['status']);
        self::assertSame(['break_start', 'clock_out'], $s['actions']);

        $s = $this->punchAt('2026-06-10 12:00:00', 'break_start');
        self::assertSame('on_break', $s['status']);
        self::assertSame(['break_end', 'clock_out'], $s['actions'], '休憩中に退勤すると休憩を終えて退勤する');

        $s = $this->punchAt('2026-06-10 12:45:00', 'break_end');
        self::assertSame(45, $s['break_minutes']);

        $s = $this->punchAt('2026-06-10 19:10:00', 'clock_out');
        self::assertSame('finished', $s['status']);
        self::assertSame([], $s['actions']);

        $r = (new AttendanceRepository($this->pdo))->findByUserDate((int) $this->u['employee']['id'], '2026-06-10');
        // 08:55 〜 19:10 = 615 分 − 休憩 45 分 = 570 分、残業 90 分
        self::assertSame([570, 90, 0, 45], [(int) $r['work_minutes'], (int) $r['overtime_minutes'], (int) $r['holiday_work_minutes'], (int) $r['applied_break_minutes']]);
        self::assertSame('4', (string) $this->scalar("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'attendance.%'"));
    }

    public function testWrongOrderIsRejected(): void
    {
        $id = (int) $this->u['employee']['id'];
        $this->login('employee');
        $this->assertFails(409, fn () => $this->attendance()->punch($id, 'clock_out'), '出勤前の退勤');
        $this->assertFails(409, fn () => $this->attendance()->punch($id, 'break_start'), '出勤前の休憩');
        $this->attendance()->punch($id, 'clock_in');
        $this->assertFails(409, fn () => $this->attendance()->punch($id, 'clock_in'), '二重の出勤');
        $this->assertFails(409, fn () => $this->attendance()->punch($id, 'break_end'), '休憩前の休憩終了');
        $this->assertFails(422, fn () => $this->attendance()->punch($id, 'unknown'), '不正な種類');
    }

    public function testBreakIsClosedAtClockOut(): void
    {
        $this->punchAt('2026-06-10 09:00:00', 'clock_in');
        $this->punchAt('2026-06-10 17:30:00', 'break_start');
        $s = $this->punchAt('2026-06-10 18:00:00', 'clock_out');
        self::assertSame(30, $s['break_minutes']);
        self::assertSame(510, $s['work_minutes']);
    }

    public function testNightShiftBelongsToStartDay(): void
    {
        // 日付の切り替えは 5 時。翌日 2 時の退勤は前日の勤務
        $this->punchAt('2026-06-10 17:00:00', 'clock_in');
        $s = $this->punchAt('2026-06-11 02:00:00', 'clock_out');
        self::assertSame('2026-06-10', $s['work_date']);
        self::assertSame('finished', $s['status']);
        self::assertSame(480, $s['work_minutes']); // 9 時間 − 自動控除 60 分
        // 5 時を過ぎると新しい勤務日
        $s = $this->punchAt('2026-06-11 05:00:00', 'clock_in');
        self::assertSame('2026-06-11', $s['work_date']);
    }

    public function testHolidayWork(): void
    {
        $this->punchAt('2026-06-13 10:00:00', 'clock_in'); // 土曜
        $s = $this->punchAt('2026-06-13 15:00:00', 'clock_out');
        $r = (new AttendanceRepository($this->pdo))->findByUserDate((int) $this->u['employee']['id'], '2026-06-13');
        self::assertSame(300, $s['work_minutes']);
        self::assertSame([0, 300], [(int) $r['overtime_minutes'], (int) $r['holiday_work_minutes']]);
    }

    public function testMissingClockOutIsReported(): void
    {
        $this->punchAt('2026-06-09 09:00:00', 'clock_in');
        Clock::freeze('2026-06-10 08:00:00');
        self::assertSame('2026-06-09', $this->attendance()->state((int) $this->u['employee']['id'])['missing_clock_out_date']);
        // 今日出勤しても、前日の退勤漏れは表示し続ける
        $s = $this->punchAt('2026-06-10 09:00:00', 'clock_in');
        self::assertSame('2026-06-09', $s['missing_clock_out_date']);
    }
}
