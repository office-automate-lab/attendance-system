<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\AttendanceCalculator;
use App\Domain\WorkRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AttendanceCalculatorTest extends TestCase
{
    private function calc(?WorkRules $rules = null): AttendanceCalculator
    {
        return new AttendanceCalculator($rules ?? new WorkRules());
    }

    private static function t(string $s): \DateTimeImmutable
    {
        return new \DateTimeImmutable($s);
    }

    /** @return iterable<string,array{string,string,int,bool,int,int,int,int,bool}> 出勤・退勤・休憩・休日 → 休憩・実働・残業・休日労働・自動控除 */
    public static function cases(): iterable
    {
        yield '定時 (9-18, 休憩 60)' => ['2026-04-01 09:00', '2026-04-01 18:00', 60, false, 60, 480, 0, 0, false];
        yield '残業 2 時間' => ['2026-04-01 09:00', '2026-04-01 20:00', 60, false, 60, 600, 120, 0, false];
        yield '休憩未入力で 6 時間超 → 既定 60 分を控除' => ['2026-04-01 09:00', '2026-04-01 18:00', 0, false, 60, 480, 0, 0, true];
        yield 'ちょうど 6 時間は自動控除しない' => ['2026-04-01 09:00', '2026-04-01 15:00', 0, false, 0, 360, 0, 0, false];
        yield '6 時間 1 分は自動控除' => ['2026-04-01 09:00', '2026-04-01 15:01', 0, false, 60, 301, 0, 0, true];
        yield '休憩を入力していれば自動控除しない' => ['2026-04-01 09:00', '2026-04-01 18:00', 30, false, 30, 510, 30, 0, false];
        yield '休日出勤は全て休日労働' => ['2026-04-04 10:00', '2026-04-04 15:00', 60, true, 60, 240, 0, 240, false];
        yield '日をまたぐ勤務' => ['2026-04-01 15:00', '2026-04-02 00:30', 60, false, 60, 510, 30, 0, false];
        yield '秒は切り捨て' => ['2026-04-01 09:00:59', '2026-04-01 18:00:10', 60, false, 60, 480, 0, 0, false];
        yield '休憩が勤務より長い場合は勤務時間まで' => ['2026-04-01 09:00', '2026-04-01 09:30', 90, false, 30, 0, 0, 0, false];
        yield '0 分勤務' => ['2026-04-01 09:00', '2026-04-01 09:00', 0, false, 0, 0, 0, 0, false];
    }

    #[DataProvider('cases')]
    public function testCalculate(string $in, string $out, int $break, bool $holiday, int $expBreak, int $work, int $overtime, int $holidayWork, bool $auto): void
    {
        $r = $this->calc()->calculate(self::t($in), self::t($out), $break, $holiday);
        self::assertSame([$expBreak, $work, $overtime, $holidayWork, $auto], [$r->appliedBreakMinutes, $r->workMinutes, $r->overtimeMinutes, $r->holidayWorkMinutes, $r->autoBreakApplied]);
    }

    public function testAutoBreakCanBeDisabled(): void
    {
        $r = $this->calc(new WorkRules(autoBreakEnabled: false))->calculate(self::t('2026-04-01 09:00'), self::t('2026-04-01 18:00'), 0, false);
        self::assertSame(540, $r->workMinutes);
        self::assertSame(60, $r->overtimeMinutes);
    }

    public function testScheduledMinutesFromRules(): void
    {
        $r = $this->calc(new WorkRules(scheduledMinutes: 450))->calculate(self::t('2026-04-01 09:00'), self::t('2026-04-01 18:00'), 60, false);
        self::assertSame(30, $r->overtimeMinutes);
    }

    public function testRejectsClockOutBeforeClockIn(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->calc()->calculate(self::t('2026-04-01 18:00'), self::t('2026-04-01 09:00'), 0, false);
    }

    public function testRejectsSpanOver24Hours(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->calc()->calculate(self::t('2026-04-01 09:00'), self::t('2026-04-02 09:01'), 60, false);
    }

    public function testRejectsNegativeBreak(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->calc()->calculate(self::t('2026-04-01 09:00'), self::t('2026-04-01 18:00'), -1, false);
    }
}
