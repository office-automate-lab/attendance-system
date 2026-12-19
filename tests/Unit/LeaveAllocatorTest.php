<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\LeaveAllocator;
use PHPUnit\Framework\TestCase;

final class LeaveAllocatorTest extends TestCase
{
    /** @return list<array<string,mixed>> */
    private static function grants(): array
    {
        return [
            ['id' => 2, 'grant_date' => '2026-04-01', 'expires_on' => '2028-03-31', 'days' => '11.0', 'used_days' => '0.0'],
            ['id' => 1, 'grant_date' => '2025-04-01', 'expires_on' => '2027-03-31', 'days' => '10.0', 'used_days' => '9.5'],
        ];
    }

    public function testUsesGrantsExpiringFirst(): void
    {
        $alloc = LeaveAllocator::allocate(self::grants(), 2.0, '2026-06-01', '2026-06-02');
        self::assertSame([['grant_id' => 1, 'days' => 0.5], ['grant_id' => 2, 'days' => 1.5]], $alloc);
    }

    public function testHalfDay(): void
    {
        self::assertSame([['grant_id' => 1, 'days' => 0.5]], LeaveAllocator::allocate(self::grants(), 0.5, '2026-06-01', '2026-06-01'));
    }

    public function testIgnoresGrantsNotValidForWholePeriod(): void
    {
        // 2027-03-31 で失効する付与分は、期間が失効日をまたぐ休暇には使わない
        $alloc = LeaveAllocator::allocate(self::grants(), 1.0, '2027-03-31', '2027-04-01');
        self::assertSame([['grant_id' => 2, 'days' => 1.0]], $alloc);
        // 付与日より前の休暇にも使わない
        $this->expectException(\DomainException::class);
        LeaveAllocator::allocate(self::grants(), 1.0, '2026-03-31', '2026-03-31');
    }

    public function testInsufficientBalance(): void
    {
        $this->expectException(\DomainException::class);
        LeaveAllocator::allocate(self::grants(), 12.0, '2026-06-01', '2026-06-30');
    }

    public function testBalance(): void
    {
        self::assertSame(11.5, LeaveAllocator::balance(self::grants(), '2026-06-01'));
        self::assertSame(0.5, LeaveAllocator::balance(self::grants(), '2026-03-31'));
        self::assertSame(11.0, LeaveAllocator::balance(self::grants(), '2027-04-01'));
        self::assertSame(0.0, LeaveAllocator::balance(self::grants(), '2028-04-01'));
    }

    public function testNoFloatingPointDrift(): void
    {
        $grants = [['id' => 1, 'grant_date' => '2026-01-01', 'expires_on' => '2027-12-31', 'days' => 0.1 + 0.2 + 0.2, 'used_days' => 0]];
        self::assertSame([['grant_id' => 1, 'days' => 0.5]], LeaveAllocator::allocate($grants, 0.5, '2026-06-01', '2026-06-01'));
    }
}
