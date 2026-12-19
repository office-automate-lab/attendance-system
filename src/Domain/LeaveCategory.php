<?php

declare(strict_types=1);

namespace App\Domain;

/** 休暇種別の区分 */
enum LeaveCategory: string
{
    case Paid = 'paid';        // 年次有給休暇 (残日数を使う)
    case Special = 'special';  // 特別休暇
    case Absence = 'absence';  // 欠勤

    public function label(): string
    {
        return match ($this) {
            self::Paid => '年次有給休暇',
            self::Special => '特別休暇',
            self::Absence => '欠勤',
        };
    }

    public function usesBalance(): bool
    {
        return $this === self::Paid;
    }
}
