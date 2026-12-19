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

    /** 申請画面の種類の説明 (名前と同じ言葉を繰り返さない) */
    public function hint(bool $isPaid): string
    {
        return match ($this) {
            self::Paid => '残日数から使用',
            self::Special => $isPaid ? '特別休暇 (有給)' : '特別休暇 (無給)',
            self::Absence => '無給',
        };
    }

    public function usesBalance(): bool
    {
        return $this === self::Paid;
    }
}
