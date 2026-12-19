<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 会社カレンダー: 定休曜日 + 祝日・会社休日。休暇日数の計算と休日労働の判定に使う。
 */
final class WorkCalendar
{
    /**
     * @param list<int> $weeklyHolidays 0 = 日曜 〜 6 = 土曜
     * @param array<string,string> $holidays 'Y-m-d' => 名称
     */
    public function __construct(private array $weeklyHolidays, private array $holidays)
    {
    }

    public function isWorkingDay(string $date): bool
    {
        return !$this->isHoliday($date);
    }

    public function isHoliday(string $date): bool
    {
        if (isset($this->holidays[$date])) {
            return true;
        }
        $dow = (int) (new \DateTimeImmutable($date))->format('w');
        return in_array($dow, $this->weeklyHolidays, true);
    }

    /** 祝日・会社休日の名称 (定休曜日だけの日は null) */
    public function holidayName(string $date): ?string
    {
        return $this->holidays[$date] ?? null;
    }

    /** 期間内の営業日 @return list<string> */
    public function workingDays(string $start, string $end): array
    {
        $days = [];
        $d = new \DateTimeImmutable($start);
        $last = new \DateTimeImmutable($end);
        while ($d <= $last) {
            $s = $d->format('Y-m-d');
            if ($this->isWorkingDay($s)) {
                $days[] = $s;
            }
            $d = $d->modify('+1 day');
        }
        return $days;
    }
}
