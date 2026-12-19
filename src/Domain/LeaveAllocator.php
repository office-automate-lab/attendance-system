<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 有給休暇の消化: 休暇の開始日に有効な付与のうち、有効期限の近いものから順に使う。
 */
final class LeaveAllocator
{
    /**
     * @param list<array{id:int, grant_date:string, expires_on:string, days:float|string, used_days:float|string}> $grants
     * @return list<array{grant_id:int, days:float}>
     * @throws \DomainException 残日数が足りない
     */
    public static function allocate(array $grants, float $days, string $leaveStart, string $leaveEnd): array
    {
        $usable = array_values(array_filter($grants, static fn (array $g) => $g['grant_date'] <= $leaveStart && $g['expires_on'] >= $leaveEnd));
        usort($usable, static fn (array $a, array $b) => [$a['expires_on'], $a['id']] <=> [$b['expires_on'], $b['id']]);

        $need = self::toHalves($days);
        $out = [];
        foreach ($usable as $g) {
            if ($need <= 0) {
                break;
            }
            $remaining = self::toHalves((float) $g['days']) - self::toHalves((float) $g['used_days']);
            if ($remaining <= 0) {
                continue;
            }
            $take = min($remaining, $need);
            $out[] = ['grant_id' => (int) $g['id'], 'days' => $take / 2.0];
            $need -= $take;
        }
        if ($need > 0) {
            throw new \DomainException('有給休暇の残日数が足りません。');
        }
        return $out;
    }

    /**
     * 指定日に使える残日数
     * @param list<array{grant_date:string, expires_on:string, days:float|string, used_days:float|string}> $grants
     */
    public static function balance(array $grants, string $asOf): float
    {
        $halves = 0;
        foreach ($grants as $g) {
            if ($g['grant_date'] <= $asOf && $g['expires_on'] >= $asOf) {
                $halves += self::toHalves((float) $g['days']) - self::toHalves((float) $g['used_days']);
            }
        }
        return $halves / 2;
    }

    /** 0.5 日単位の整数に変換して計算する (浮動小数点の誤差を避ける) */
    public static function toHalves(float $days): int
    {
        return (int) round($days * 2);
    }
}
