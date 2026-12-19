<?php

declare(strict_types=1);

namespace App\Domain;

/** 権限 */
enum Role: string
{
    case Employee = 'employee';
    case Approver = 'approver';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Employee => '一般社員',
            self::Approver => '承認者',
            self::Admin => 'システム管理者',
        };
    }

    public function canApprove(): bool
    {
        return $this !== self::Employee;
    }

    /** @return array<string,string> 値 => 表示名 */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $c) {
            $out[$c->value] = $c->label();
        }
        return $out;
    }
}
