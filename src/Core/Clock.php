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

    /** 一時的に時刻を変える処理が、終わったあとに元の状態 (固定していた時刻を含む) へ戻すために使う */
    public static function frozenAt(): ?string
    {
        return self::$frozen?->format('Y-m-d H:i:s');
    }
}
