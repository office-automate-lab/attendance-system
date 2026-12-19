<?php

declare(strict_types=1);

namespace App\Domain;

/** 分 ⇔ 表示 (7:30 = 7 時間 30 分) */
final class Duration
{
    public static function format(int $minutes): string
    {
        $sign = $minutes < 0 ? '-' : '';
        $m = abs($minutes);
        return sprintf('%s%d:%02d', $sign, intdiv($m, 60), $m % 60);
    }

    /** 小数の時間 (CSV 用): 450 → "7.50" */
    public static function hours(int $minutes): string
    {
        return number_format($minutes / 60, 2, '.', '');
    }
}
