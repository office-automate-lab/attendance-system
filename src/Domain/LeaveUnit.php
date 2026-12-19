<?php

declare(strict_types=1);

namespace App\Domain;

/** 休暇の取得単位 */
enum LeaveUnit: string
{
    case Full = 'full';
    case Am = 'am';
    case Pm = 'pm';

    public function label(): string
    {
        return match ($this) {
            self::Full => '全日',
            self::Am => '午前半休',
            self::Pm => '午後半休',
        };
    }

    public function isHalf(): bool
    {
        return $this !== self::Full;
    }

    /** 同じ日に両方取れるか (午前半休と午後半休だけが両立する) */
    public function overlapsWith(self $other): bool
    {
        if ($this === self::Full || $other === self::Full) {
            return true;
        }
        return $this === $other;
    }
}
