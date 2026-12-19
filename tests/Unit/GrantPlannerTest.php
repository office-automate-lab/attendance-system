<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\GrantPlanner;
use PHPUnit\Framework\TestCase;

final class GrantPlannerTest extends TestCase
{
    private const RULES = [6 => 10.0, 18 => 11.0, 30 => 12.0, 42 => 14.0, 54 => 16.0, 66 => 18.0, 78 => 20.0];

    public function testFirstGrantAfterSixMonths(): void
    {
        $p = new GrantPlanner(self::RULES, 24);
        self::assertSame([], $p->due('2026-04-01', '2026-09-30', []));
        $due = $p->due('2026-04-01', '2026-10-01', []);
        self::assertSame([['service_months' => 6, 'grant_date' => '2026-10-01', 'expires_on' => '2028-09-30', 'days' => 10.0]], $due);
    }

    public function testSkipsAlreadyGranted(): void
    {
        $p = new GrantPlanner(self::RULES, 24);
        $due = $p->due('2024-04-01', '2026-04-01', [6]);
        self::assertSame([18], array_column($due, 'service_months'), '30 か月 (2026-10-01) はまだ先');
    }

    public function testRepeatsLastStageEveryTwelveMonths(): void
    {
        $p = new GrantPlanner(self::RULES, 24);
        $due = $p->due('2015-04-01', '2026-12-19', []);
        $months = array_column($due, 'service_months');
        self::assertSame([6, 18, 30, 42, 54, 66, 78, 90, 102, 114, 126, 138], $months);
        self::assertSame(20.0, $due[count($due) - 1]['days']);
        self::assertSame('2026-10-01', $due[count($due) - 1]['grant_date']);
    }

    public function testMonthEndIsClamped(): void
    {
        self::assertSame('2026-02-28', GrantPlanner::addMonths('2026-01-31', 1));
        self::assertSame('2028-02-29', GrantPlanner::addMonths('2027-08-31', 6));
        self::assertSame('2027-01-15', GrantPlanner::addMonths('2026-07-15', 6));
        $p = new GrantPlanner(self::RULES, 24);
        self::assertSame('2028-08-30', $p->expiresOn('2026-08-31'));
    }

    public function testEmptyRules(): void
    {
        self::assertSame([], (new GrantPlanner([], 24))->due('2000-01-01', '2026-01-01', []));
    }
}
