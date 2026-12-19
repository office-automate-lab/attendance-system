<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 実働・残業・休日労働の計算 (1 分単位、切り捨て)。
 *
 *  拘束時間 = 退勤 − 出勤
 *  休憩     = 記録した休憩の合計。1 回も記録がなく拘束時間が基準 (既定 6 時間) を超えたら、既定の休憩 (60 分) を自動で差し引く
 *  実働     = 拘束時間 − 休憩 (0 未満にはしない)
 *  平日     : 残業 = 実働 − 所定労働時間 (超えた分だけ)
 *  休日     : 実働をすべて休日労働とする (残業には入れない)
 *
 * 法令上の「法定時間外」「法定休日」の判定は行わない (会社の規程に合わせて集計結果を確認すること)。
 */
final class AttendanceCalculator
{
    public const MAX_SPAN_MINUTES = 24 * 60;

    public function __construct(private WorkRules $rules)
    {
    }

    public function calculate(\DateTimeImmutable $clockIn, \DateTimeImmutable $clockOut, int $recordedBreakMinutes, bool $isHoliday): AttendanceResult
    {
        $span = self::minutesBetween($clockIn, $clockOut);
        if ($span < 0) {
            throw new \InvalidArgumentException('退勤は出勤より後の時刻にしてください。');
        }
        if ($span > self::MAX_SPAN_MINUTES) {
            throw new \InvalidArgumentException('出勤から退勤までは 24 時間以内にしてください。');
        }
        if ($recordedBreakMinutes < 0) {
            throw new \InvalidArgumentException('休憩時間は 0 分以上にしてください。');
        }

        $break = min($recordedBreakMinutes, $span);
        $auto = false;
        if ($recordedBreakMinutes === 0 && $this->rules->autoBreakEnabled && $span > $this->rules->autoBreakThresholdMinutes) {
            $break = min($this->rules->defaultBreakMinutes, $span);
            $auto = $break > 0;
        }
        $work = max(0, $span - $break);
        $overtime = $isHoliday ? 0 : max(0, $work - $this->rules->scheduledMinutes);
        $holiday = $isHoliday ? $work : 0;

        return new AttendanceResult($span, $break, $work, $overtime, $holiday, $auto);
    }

    /** 秒は切り捨てて分で数える (09:00:59 → 09:00) */
    public static function minutesBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        $a = intdiv($from->getTimestamp(), 60);
        $b = intdiv($to->getTimestamp(), 60);
        return $b - $a;
    }
}
