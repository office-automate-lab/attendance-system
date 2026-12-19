<?php

declare(strict_types=1);

namespace App\Domain;

/** 申請 (勤怠修正・休暇) の状態 */
enum RequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => '申請中',
            self::Approved => '承認済み',
            self::Rejected => '却下',
            self::Cancelled => '取消',
        };
    }

    /** バッジの色 */
    public function variant(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'neutral',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $c) {
            $out[$c->value] = $c->label();
        }
        return $out;
    }
}
