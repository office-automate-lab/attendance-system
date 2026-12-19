<?php

declare(strict_types=1);

namespace App\Domain;

final class AttendanceResult
{
    public function __construct(
        public readonly int $spanMinutes,
        public readonly int $appliedBreakMinutes,
        public readonly int $workMinutes,
        public readonly int $overtimeMinutes,
        public readonly int $holidayWorkMinutes,
        public readonly bool $autoBreakApplied,
    ) {
    }
}
