<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 勤務の計算に使う会社のルール (システム設定の値)。
 */
final class WorkRules
{
    /** @param list<int> $weeklyHolidays 定休曜日 (0 = 日曜 〜 6 = 土曜) */
    public function __construct(
        public readonly int $scheduledMinutes = 480,
        public readonly bool $autoBreakEnabled = true,
        public readonly int $autoBreakThresholdMinutes = 360,
        public readonly int $defaultBreakMinutes = 60,
        public readonly array $weeklyHolidays = [0, 6],
        public readonly int $overtimeAlertMinutes = 2700,
        public readonly int $paidLeaveExpiryMonths = 24,
        public readonly int $sessionTimeoutMinutes = 120,
    ) {
    }

    /** @param array<string,string> $settings settings テーブルの値 */
    public static function fromSettings(array $settings): self
    {
        $int = static fn (string $key, int $default): int => isset($settings[$key]) && preg_match('/^\d+$/', $settings[$key])
            ? (int) $settings[$key] : $default;
        $weekly = [];
        foreach (explode(',', $settings['weekly_holidays'] ?? '0,6') as $d) {
            if (preg_match('/^[0-6]$/', trim($d))) {
                $weekly[] = (int) trim($d);
            }
        }
        return new self(
            $int('scheduled_work_minutes', 480),
            ($settings['auto_break_enabled'] ?? '1') === '1',
            $int('auto_break_threshold_minutes', 360),
            $int('default_break_minutes', 60),
            array_values(array_unique($weekly)),
            $int('overtime_alert_minutes', 2700),
            max(1, $int('paid_leave_expiry_months', 24)),
            max(5, $int('session_timeout_minutes', 120)),
        );
    }
}
