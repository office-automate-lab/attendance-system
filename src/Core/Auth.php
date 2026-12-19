<?php

declare(strict_types=1);

namespace App\Core;

use App\Domain\Role;

/**
 * ログイン中のユーザー。セッションには user_id と session_version だけを持ち、
 * 毎リクエスト DB から読み直す (権限変更・無効化・パスワード変更を即時に反映するため)。
 */
final class Auth
{
    /** @var array<string,mixed>|null */
    private static ?array $user = null;

    /** @param array<string,mixed>|null $user */
    public static function setUser(?array $user): void
    {
        self::$user = $user;
    }

    /** @return array<string,mixed>|null */
    public static function user(): ?array
    {
        return self::$user;
    }

    public static function check(): bool
    {
        return self::$user !== null;
    }

    public static function id(): int
    {
        return (int) (self::$user['id'] ?? 0);
    }

    public static function role(): ?Role
    {
        return self::$user === null ? null : Role::tryFrom((string) self::$user['role']);
    }

    public static function isAdmin(): bool
    {
        return self::role() === Role::Admin;
    }

    /** 承認者または管理者 */
    public static function canApprove(): bool
    {
        return self::role()?->canApprove() ?? false;
    }

    /** @param list<string> $roles */
    public static function hasAnyRole(array $roles): bool
    {
        return self::$user !== null && in_array((string) self::$user['role'], $roles, true);
    }

    public static function login(int $userId, int $sessionVersion): void
    {
        Session::regenerate();
        Csrf::rotate();
        $_SESSION['user_id'] = $userId;
        $_SESSION['session_version'] = $sessionVersion;
        $_SESSION['last_activity'] = time();
    }

    public static function logout(): void
    {
        self::$user = null;
        Session::destroy();
    }

    public static function sessionUserId(): ?int
    {
        $id = $_SESSION['user_id'] ?? null;
        return is_int($id) ? $id : null;
    }
}
