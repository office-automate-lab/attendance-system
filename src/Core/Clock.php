<?php

declare(strict_types=1);

namespace App\Core;

/**
 * 現在時刻。テストでは freeze() で固定できる (打刻・日付判定を再現可能にするため)。
 */
final class Clock
{
    private static ?\DateTimeImmutable $frozen = null;

    public static function now(): \DateTimeImmutable
    {
        return self::$frozen ?? new \DateTimeImmutable('now');
    }

    public static function today(): string
    {
        return self::now()->format('Y-m-d');
    }

    public static function freeze(?string $datetime): void
    {
        self::$frozen = $datetime === null ? null : new \DateTimeImmutable($datetime);
    }
}
