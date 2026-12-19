<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Role;

/**
 * 承認・閲覧の範囲。ルーターの権限チェック (画面・API 単位) に加えて、データ単位でここを確認する。
 *  - 管理者: 全社
 *  - 承認者: 自分の部署
 *  - 一般社員: 自分だけ (休暇カレンダーは自部署の予定を見られる)
 *  - 自分の申請は承認・却下できない
 */
final class ApprovalPolicy
{
    /** @param array<string,mixed> $actor @param array<string,mixed> $applicant */
    public static function canDecide(array $actor, array $applicant): bool
    {
        if ((int) $actor['id'] === (int) $applicant['id']) {
            return false;
        }
        return match (Role::tryFrom((string) $actor['role'])) {
            Role::Admin => true,
            Role::Approver => $actor['department_id'] !== null && (int) $actor['department_id'] === (int) ($applicant['department_id'] ?? 0),
            default => false,
        };
    }

    /** 承認待ち一覧などの絞り込み条件 @param array<string,mixed> $actor @return array{department_id?:int, exclude_user_id:int} */
    public static function approvalScope(array $actor): array
    {
        $scope = ['exclude_user_id' => (int) $actor['id']];
        if ((string) $actor['role'] !== Role::Admin->value) {
            $scope['department_id'] = (int) ($actor['department_id'] ?? 0); // 部署なし = 0 (該当なし)
        }
        return $scope;
    }

    /** 他の社員の勤務実績を見られるか @param array<string,mixed> $actor @param array<string,mixed> $target */
    public static function canViewUser(array $actor, array $target): bool
    {
        if ((int) $actor['id'] === (int) $target['id']) {
            return true;
        }
        return match (Role::tryFrom((string) $actor['role'])) {
            Role::Admin => true,
            Role::Approver => $actor['department_id'] !== null && (int) $actor['department_id'] === (int) ($target['department_id'] ?? 0),
            default => false,
        };
    }

    /**
     * 一覧・カレンダーで見られる部署。null = 全社 (管理者で絞り込みなし)
     * @param array<string,mixed> $actor
     */
    public static function departmentScope(array $actor, ?int $requested): ?int
    {
        if ((string) $actor['role'] === Role::Admin->value) {
            return $requested;
        }
        return (int) ($actor['department_id'] ?? 0);
    }
}
