<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Auth;
use App\Repository\AuditLogRepository;
use PDO;

/**
 * 監査ログ (操作履歴)。誰が・いつ・何をしたかを記録する。
 * 業務処理と同じトランザクションの中で書き込み、処理が失敗したらログも残らない。
 */
final class AuditLogger
{
    /** 操作の種類 => 表示名 (監査ログ画面の絞り込みにも使う) */
    public const ACTIONS = [
        'auth.login' => 'ログイン',
        'auth.login_failed' => 'ログイン失敗',
        'auth.logout' => 'ログアウト',
        'auth.password_changed' => 'パスワード変更',
        'attendance.clock_in' => '出勤打刻',
        'attendance.break_start' => '休憩開始',
        'attendance.break_end' => '休憩終了',
        'attendance.clock_out' => '退勤打刻',
        'correction.apply' => '勤怠修正の申請',
        'correction.approve' => '勤怠修正の承認',
        'correction.reject' => '勤怠修正の却下',
        'correction.cancel' => '勤怠修正の取消',
        'leave.apply' => '休暇の申請',
        'leave.approve' => '休暇の承認',
        'leave.reject' => '休暇の却下',
        'leave.cancel' => '休暇の取消',
        'grant.auto' => '有給の一括付与',
        'grant.manual' => '有給の個別付与',
        'grant_rules.update' => '付与ルールの変更',
        'user.create' => '社員の登録',
        'user.update' => '社員の編集',
        'user.deactivate' => '社員の無効化',
        'user.activate' => '社員の有効化',
        'user.unlock' => 'ロック解除',
        'user.password_reset' => 'パスワード再設定',
        'department.create' => '部署の登録',
        'department.update' => '部署の編集',
        'department.deactivate' => '部署の無効化',
        'department.activate' => '部署の有効化',
        'holiday.create' => '休日の登録',
        'holiday.delete' => '休日の削除',
        'leave_type.create' => '休暇種別の登録',
        'leave_type.update' => '休暇種別の編集',
        'settings.update' => 'システム設定の変更',
        'announcement.create' => 'お知らせの登録',
        'announcement.update' => 'お知らせの編集',
        'announcement.delete' => 'お知らせの削除',
        'export.csv' => 'CSV 出力',
    ];

    private static string $ip = '';

    public function __construct(private PDO $pdo)
    {
    }

    public static function setIp(string $ip): void
    {
        self::$ip = $ip;
    }

    /** @param array<string,mixed>|null $actor 省略時はログイン中のユーザー */
    public function log(string $action, string $targetType = '', ?int $targetId = null, string $summary = '', ?array $actor = null, ?string $actorName = null): void
    {
        $actor ??= Auth::user();
        (new AuditLogRepository($this->pdo))->insert(
            $actor !== null ? (int) $actor['id'] : null,
            $actorName ?? (string) ($actor['name'] ?? ''),
            $action,
            $targetType,
            $targetId,
            $summary,
            self::$ip
        );
    }

    public static function label(string $action): string
    {
        return self::ACTIONS[$action] ?? $action;
    }
}
