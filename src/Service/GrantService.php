<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Core\Validator;
use App\Domain\GrantPlanner;
use App\Repository\GrantRuleRepository;
use App\Repository\LeaveGrantRepository;
use App\Repository\UserRepository;
use PDO;

/**
 * 有給休暇の付与 (付与ルールによる一括付与と、個別の手動付与)。
 * 付与日数・有効期限は管理画面の設定に従う。法令への適合は保証しない。
 */
final class GrantService
{
    private LeaveGrantRepository $grants;
    private UserRepository $users;

    public function __construct(private PDO $pdo, private Workplace $workplace, private AuditLogger $audit)
    {
        $this->grants = new LeaveGrantRepository($pdo);
        $this->users = new UserRepository($pdo);
    }

    public function planner(): GrantPlanner
    {
        return new GrantPlanner((new GrantRuleRepository($this->pdo))->map(), $this->workplace->rules()->paidLeaveExpiryMonths);
    }

    /**
     * 基準日までに到達した段階を付与する (同じ段階は二重に付与しない。基準日に既に失効している段階は付与しない)
     * @param array<string,mixed>|null $actor
     * @return list<array{user_id:int, name:string, service_months:int, grant_date:string, days:float}>
     */
    public function runAuto(?array $actor, string $asOf): array
    {
        if (!Validator::isValidDate($asOf)) {
            throw ServiceException::invalid(['as_of' => '基準日は正しい日付で入力してください。']);
        }
        $planner = $this->planner();
        $made = [];
        foreach ($this->users->active() as $u) {
            $userId = (int) $u['id'];
            $made = array_merge($made, Database::transaction($this->pdo, function () use ($userId, $u, $planner, $asOf, $actor): array {
                $this->users->lock($userId);
                $out = [];
                foreach ($planner->due((string) $u['hire_date'], $asOf, $this->grants->grantedMonths($userId)) as $g) {
                    if ($g['expires_on'] < $asOf) {
                        continue;
                    }
                    $this->grants->create($g + [
                        'user_id' => $userId, 'kind' => 'auto', 'note' => "勤続 {$g['service_months']} か月",
                        'created_by' => $actor !== null ? (int) $actor['id'] : null,
                    ]);
                    $out[] = ['user_id' => $userId, 'name' => (string) $u['name']] + $g;
                }
                return $out;
            }));
        }
        if ($actor !== null) {
            $this->audit->log('grant.auto', 'leave_grant', null, sprintf('基準日 %s で一括付与 (%d 件)', $asOf, count($made)), $actor);
        }
        return $made;
    }

    /**
     * 個別に付与する (中途入社の調整・特別付与など)
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $input user_id, days, grant_date, note
     */
    public function manual(array $actor, array $input): int
    {
        $data = [
            'user_id' => Validator::ascii($input['user_id'] ?? ''),
            'days' => Validator::ascii($input['days'] ?? ''),
            'grant_date' => Validator::ascii($input['grant_date'] ?? ''),
            'note' => Validator::text($input['note'] ?? ''),
        ];
        $v = (new Validator($data))
            ->halfStep('days', 0.5, 40, '付与日数')
            ->date('grant_date', '付与日')
            ->required('note', '付与の理由')
            ->maxLength('note', 200, '付与の理由');
        $user = preg_match('/^\d+$/', $data['user_id']) ? $this->users->find((int) $data['user_id']) : null;
        if ($user === null || !(int) $user['is_active']) {
            $v->add('user_id', '社員を選択してください。');
        }
        if ($v->fails()) {
            throw ServiceException::invalid($v->errors());
        }
        $userId = (int) $user['id'];
        return Database::transaction($this->pdo, function () use ($actor, $data, $userId, $user): int {
            $this->users->lock($userId);
            $id = $this->grants->create([
                'user_id' => $userId, 'grant_date' => $data['grant_date'],
                'expires_on' => $this->planner()->expiresOn($data['grant_date']), 'days' => (float) $data['days'],
                'kind' => 'manual', 'service_months' => null, 'note' => $data['note'], 'created_by' => (int) $actor['id'],
            ]);
            $this->audit->log('grant.manual', 'leave_grant', $id, sprintf('%s さんに %s 日を付与 (%s)', $user['name'], LeaveService::days((float) $data['days']), $data['note']), $actor);
            return $id;
        });
    }
}
