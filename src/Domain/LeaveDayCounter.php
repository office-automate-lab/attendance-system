<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 休暇の日数 = 期間内の営業日の数 (半休は 0.5 日、1 日だけ指定できる)。
 * 画面の目安表示 (public/assets/js/lib/leave-days.js) と同じ規則。両方を tests/fixtures/leave-days.json で検証する。
 */
final class LeaveDayCounter
{
    public const MAX_SPAN_DAYS = 31;

    public function __construct(private WorkCalendar $calendar)
    {
    }

    /**
     * @return float 日数 (0 なら期間内に営業日がない)
     * @throws \InvalidArgumentException 期間・単位が不正
     */
    public function count(string $start, string $end, LeaveUnit $unit): float
    {
        $s = new \DateTimeImmutable($start);
        $e = new \DateTimeImmutable($end);
        if ($e < $s) {
            throw new \InvalidArgumentException('終了日は開始日以降の日付にしてください。');
        }
        if ((int) $s->diff($e)->days + 1 > self::MAX_SPAN_DAYS) {
            throw new \InvalidArgumentException('1 回の申請は ' . self::MAX_SPAN_DAYS . ' 日以内にしてください。');
        }
        if ($unit->isHalf() && $start !== $end) {
            throw new \InvalidArgumentException('半休は 1 日だけ指定できます (開始日と終了日を同じ日にしてください)。');
        }
        $days = count($this->calendar->workingDays($start, $end));
        return $unit->isHalf() ? $days * 0.5 : (float) $days;
    }
}
