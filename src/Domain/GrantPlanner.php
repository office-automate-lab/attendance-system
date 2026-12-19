<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 有給休暇の付与ルール: 入社日から N か月に達した日に D 日を付与し、M か月後の前日まで有効。
 * 最後の段階のあとは、12 か月ごとに最後の段階と同じ日数を付与する (例: 78 か月 20 日 → 90 か月 20 日 → …)。
 * 同じ段階 (N) は 1 回だけ付与する。法令への適合は保証しない (ルールは管理画面で設定)。
 */
final class GrantPlanner
{
    /** @param array<int,float> $rules 勤続月数 => 付与日数 */
    public function __construct(private array $rules, private int $expiryMonths)
    {
        ksort($this->rules);
    }

    /**
     * 基準日までに到達していて、まだ付与していない段階
     * @param list<int> $grantedMonths 付与済みの段階
     * @return list<array{service_months:int, grant_date:string, expires_on:string, days:float}>
     */
    public function due(string $hireDate, string $asOf, array $grantedMonths): array
    {
        $out = [];
        foreach ($this->stages($hireDate, $asOf) as $months => $days) {
            if (in_array($months, $grantedMonths, true)) {
                continue;
            }
            $grantDate = self::addMonths($hireDate, $months);
            if ($grantDate > $asOf) {
                continue;
            }
            $out[] = [
                'service_months' => $months,
                'grant_date' => $grantDate,
                'expires_on' => $this->expiresOn($grantDate),
                'days' => (float) $days,
            ];
        }
        return $out;
    }

    /**
     * 基準日までに到達する段階 (勤続月数 => 日数)。最後の段階以降は 12 か月ごとに繰り返す
     * @return array<int,float>
     */
    public function stages(string $hireDate, string $asOf): array
    {
        $stages = $this->rules;
        if ($stages === []) {
            return [];
        }
        $lastMonths = (int) array_key_last($stages);
        $lastDays = $stages[$lastMonths];
        for ($m = $lastMonths + 12; self::addMonths($hireDate, $m) <= $asOf; $m += 12) {
            $stages[$m] = $lastDays;
        }
        return $stages;
    }

    public function expiresOn(string $grantDate): string
    {
        return (new \DateTimeImmutable(self::addMonths($grantDate, $this->expiryMonths)))->modify('-1 day')->format('Y-m-d');
    }

    /** 月を足す。月末を超える場合はその月の末日にそろえる (1/31 + 1 か月 = 2/28) */
    public static function addMonths(string $date, int $months): string
    {
        $d = new \DateTimeImmutable($date);
        $y = (int) $d->format('Y');
        $m = (int) $d->format('n') + $months;
        $y += intdiv($m - 1, 12);
        $m = ($m - 1) % 12 + 1;
        $last = (int) (new \DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m)))->format('t');
        return sprintf('%04d-%02d-%02d', $y, $m, min((int) $d->format('j'), $last));
    }
}
