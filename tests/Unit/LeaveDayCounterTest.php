<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\LeaveDayCounter;
use App\Domain\LeaveUnit;
use App\Domain\WorkCalendar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** tests/fixtures/leave-days.json を JavaScript のテスト (tests/js) と共有する */
final class LeaveDayCounterTest extends TestCase
{
    /** @return array<string,mixed> */
    private static function fixture(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/leave-days.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return iterable<string,array{array<string,mixed>}> */
    public static function cases(): iterable
    {
        foreach (self::fixture()['cases'] as $c) {
            yield $c['name'] => [$c];
        }
    }

    /** @param array<string,mixed> $case */
    #[DataProvider('cases')]
    public function testSharedFixture(array $case): void
    {
        $cal = self::fixture()['calendar'];
        $counter = new LeaveDayCounter(new WorkCalendar($cal['weeklyHolidays'], $cal['holidays']));
        if (!empty($case['error'])) {
            $this->expectException(\InvalidArgumentException::class);
        }
        $days = $counter->count($case['start'], $case['end'], LeaveUnit::from($case['unit']));
        self::assertSame((float) $case['days'], $days);
    }

    public function testHalfDayOverlapRules(): void
    {
        self::assertFalse(LeaveUnit::Am->overlapsWith(LeaveUnit::Pm), '同じ日の午前半休と午後半休は重ならない');
        self::assertTrue(LeaveUnit::Am->overlapsWith(LeaveUnit::Am));
        self::assertTrue(LeaveUnit::Full->overlapsWith(LeaveUnit::Pm));
    }
}
