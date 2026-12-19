<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Validator;
use App\Domain\LeaveAllocator;
use App\Domain\LeaveCategory;
use App\Domain\LeaveDayCounter;
use App\Domain\LeaveUnit;
use App\Domain\Role;
use App\Repository\LeaveGrantRepository;
use App\Repository\LeaveRequestRepository;
use App\Repository\LeaveTypeRepository;
use App\Repository\UserRepository;
use PDO;

/**
 * 休暇の申請・承認・却下・取消と、有給休暇の残日数。
 * 申請・承認・取消は、社員の行をロック (SELECT … FOR UPDATE) してから残日数と重複を確認し、同じトランザクションで更新する。
 */
final class LeaveService
{
    public const MAX_PAST_DAYS = 60;
    public const MAX_FUTURE_DAYS = 366;

    private LeaveRequestRepository $requests;
    private LeaveGrantRepository $grants;
    private UserRepository $users;

    public function __construct(private PDO $pdo, private Workplace $workplace, private AuditLogger $audit)
    {
        $this->requests = new LeaveRequestRepository($pdo);
        $this->grants = new LeaveGrantRepository($pdo);
        $this->users = new UserRepository($pdo);
    }

    /**
     * 入力を検証して日数を数える (申請と画面の目安表示で共通)
     * @param array<string,mixed> $input leave_type_id, unit, start_date, end_date, reason
     * @return array{type:array<string,mixed>, unit:LeaveUnit, start:string, end:string, days:float, reason:string}
     */
    public function validate(array $input, bool $forPreview = false): array
    {
        $data = [
            'leave_type_id' => Validator::ascii($input['leave_type_id'] ?? ''),
            'unit' => Validator::ascii($input['unit'] ?? 'full'),
            'start_date' => Validator::ascii($input['start_date'] ?? ''),
            'end_date' => Validator::ascii($input['end_date'] ?? ''),
            'reason' => Validator::text($input['reason'] ?? ''),
        ];
        if ($data['unit'] !== 'full' && $data['end_date'] === '') {
            $data['end_date'] = $data['start_date']; // 半休は 1 日だけ
        }
        $v = (new Validator($data))
            ->date('start_date', '開始日')
            ->date('end_date', '終了日')
            ->in('unit', ['full', 'am', 'pm'], '取得単位')
            ->maxLength('reason', 500, '理由');
        $type = preg_match('/^\d+$/', $data['leave_type_id']) ? (new LeaveTypeRepository($this->pdo))->find((int) $data['leave_type_id']) : null;
        if ($type === null || !(int) $type['is_active']) {
            $v->add('leave_type_id', '休暇の種類を選択してください。');
        }
        $unit = LeaveUnit::tryFrom($data['unit']) ?? LeaveUnit::Full;
        if ($type !== null && $unit->isHalf() && !(int) $type['allow_half_day']) {
            $v->add('unit', "「{$type['name']}」は半休で申請できません。");
        }
        if (!$forPreview && $type !== null && LeaveCategory::from((string) $type['category']) !== LeaveCategory::Paid && $data['reason'] === '') {
            $v->add('reason', '特別休暇・欠勤は理由を入力してください。');
        }

        $days = 0.0;
        if (!$v->has('start_date') && !$v->has('end_date')) {
            $today = $this->workplace->businessDate();
            $min = (new \DateTimeImmutable($today))->modify('-' . self::MAX_PAST_DAYS . ' days')->format('Y-m-d');
            $max = (new \DateTimeImmutable($today))->modify('+' . self::MAX_FUTURE_DAYS . ' days')->format('Y-m-d');
            if ($data['start_date'] < $min) {
                $v->add('start_date', self::MAX_PAST_DAYS . ' 日より前の日付は申請できません。');
            } elseif ($data['end_date'] > $max) {
                $v->add('end_date', '1 年より先の日付は申請できません。');
            } else {
                try {
                    $days = (new LeaveDayCounter($this->workplace->calendar()))->count($data['start_date'], $data['end_date'], $unit);
                    if ($days <= 0) {
                        $v->add('end_date', '期間内に営業日がありません (休日・祝日は数えません)。');
                    }
                } catch (\InvalidArgumentException $e) {
                    $v->add($unit->isHalf() ? 'unit' : 'end_date', $e->getMessage());
                }
            }
        }
        if ($v->fails()) {
            throw ServiceException::invalid($v->errors());
        }
        return ['type' => $type, 'unit' => $unit, 'start' => $data['start_date'], 'end' => $data['end_date'], 'days' => $days, 'reason' => $data['reason']];
    }

    /** @param array<string,mixed> $user @param array<string,mixed> $input @return int 申請 ID */
    public function apply(array $user, array $input): int
    {
        $in = $this->validate($input);
        $userId = (int) $user['id'];
        return Database::transaction($this->pdo, function () use ($userId, $in): int {
            $this->users->lock($userId);
            $this->assertNoOverlap($userId, $in['start'], $in['end'], $in['unit']);
            if (LeaveCategory::from((string) $in['type']['category'])->usesBalance()) {
                $available = $this->availableDays($userId, $in['start'], $in['end']);
                if ($in['days'] > $available) {
                    throw ServiceException::conflict(sprintf(
                        '有給休暇の残日数が足りません (申請 %s 日 / 申請できる日数 %s 日。申請中の有給を含めて計算しています)。',
                        self::days($in['days']), self::days(max(0, $available))
                    ));
                }
            }
            $id = $this->requests->create([
                'user_id' => $userId, 'leave_type_id' => (int) $in['type']['id'], 'start_date' => $in['start'],
                'end_date' => $in['end'], 'unit' => $in['unit']->value, 'days' => $in['days'], 'reason' => $in['reason'],
            ]);
            $this->audit->log('leave.apply', 'leave', $id, sprintf(
                '%s %s〜%s (%s, %s 日)', $in['type']['name'], $in['start'], $in['end'], $in['unit']->label(), self::days($in['days'])
            ));
            return $id;
        });
    }

    /** @param array<string,mixed> $actor */
    public function approve(array $actor, int $id, string $comment = ''): void
    {
        $this->decide($actor, $id, 'approved', $comment);
    }

    /** @param array<string,mixed> $actor */
    public function reject(array $actor, int $id, string $comment): void
    {
        if (Validator::text($comment) === '') {
            throw ServiceException::invalid(['comment' => '却下の理由を入力してください。'], '却下の理由を入力してください。');
        }
        $this->decide($actor, $id, 'rejected', $comment);
    }

    /** @param array<string,mixed> $actor */
    private function decide(array $actor, int $id, string $status, string $comment): void
    {
        $comment = mb_substr(Validator::text($comment), 0, 500);
        $peek = $this->requests->find($id);
        if ($peek === null) {
            throw HttpException::notFound();
        }
        $applicant = $this->users->find((int) $peek['user_id']);
        if ($applicant === null || !ApprovalPolicy::canDecide($actor, $applicant)) {
            throw HttpException::forbidden('この申請を承認・却下する権限がありません。');
        }
        Database::transaction($this->pdo, function () use ($actor, $id, $status, $comment, $applicant, $peek): void {
            $this->users->lock((int) $applicant['id']);
            $r = $this->requests->find($id, true);
            if ($r === null || $r['status'] !== 'pending') {
                throw ServiceException::conflict('この申請は既に処理されています。画面を更新してください。');
            }
            if ($status === 'approved' && LeaveCategory::from((string) $r['category'])->usesBalance()) {
                $grants = $this->grants->forUser((int) $r['user_id'], true);
                try {
                    $allocation = LeaveAllocator::allocate($grants, (float) $r['days'], (string) $r['start_date'], (string) $r['end_date']);
                } catch (\DomainException) {
                    throw ServiceException::conflict('有給休暇の残日数が足りないため承認できません (付与の有効期限が切れた可能性があります)。却下するか、管理者に付与を依頼してください。');
                }
                foreach ($allocation as $a) {
                    $this->grants->addUsed($a['grant_id'], $a['days']);
                    $this->grants->insertUsage($id, $a['grant_id'], $a['days']);
                }
            }
            $this->requests->decide($id, $status, (int) $actor['id'], $comment);
            $this->audit->log(
                $status === 'approved' ? 'leave.approve' : 'leave.reject',
                'leave',
                $id,
                sprintf('%s さんの %s %s〜%s を%s', $applicant['name'], $peek['type_name'], $r['start_date'], $r['end_date'], $status === 'approved' ? '承認' : '却下'),
                $actor
            );
        });
    }

    /**
     * 取消: 本人は申請中ならいつでも、承認済みは開始日より前まで。管理者は承認済みでも取り消せる。
     * 承認済みの有給を取り消すと、使った付与に日数を戻す。
     * @param array<string,mixed> $actor
     */
    public function cancel(array $actor, int $id): void
    {
        $peek = $this->requests->find($id);
        if ($peek === null) {
            throw HttpException::notFound();
        }
        $isOwner = (int) $peek['user_id'] === (int) $actor['id'];
        $isAdmin = (string) $actor['role'] === Role::Admin->value;
        if (!$isOwner && !$isAdmin) {
            throw HttpException::forbidden();
        }
        Database::transaction($this->pdo, function () use ($actor, $id, $isOwner, $isAdmin, $peek): void {
            $this->users->lock((int) $peek['user_id']);
            $r = $this->requests->find($id, true);
            if ($r === null || !in_array($r['status'], ['pending', 'approved'], true)) {
                throw ServiceException::conflict('申請中・承認済みの休暇だけを取り消せます。');
            }
            if ($r['status'] === 'approved' && !$isAdmin && $r['start_date'] <= $this->workplace->businessDate()) {
                throw ServiceException::conflict('開始日を過ぎた休暇は取り消せません。管理者に連絡してください。');
            }
            if ($r['status'] === 'approved') {
                foreach ($this->grants->usagesForRequest($id) as $u) {
                    $this->grants->addUsed((int) $u['leave_grant_id'], -(float) $u['days']);
                }
                $this->grants->deleteUsages($id);
            }
            $this->requests->cancel($id);
            $who = $isOwner ? '' : "{$peek['user_name']} さんの";
            $this->audit->log('leave.cancel', 'leave', $id, sprintf(
                '%s%s %s〜%s (%s) を取消', $who, $peek['type_name'], $r['start_date'], $r['end_date'], $r['status'] === 'approved' ? '承認済み' : '申請中'
            ), $actor);
        });
    }

    /** 期間が重なる申請中・承認済みの休暇があれば例外 */
    private function assertNoOverlap(int $userId, string $start, string $end, LeaveUnit $unit): void
    {
        foreach ($this->requests->overlapping($userId, $start, $end) as $o) {
            $otherUnit = LeaveUnit::from((string) $o['unit']);
            // 同じ 1 日の午前半休と午後半休は両立する
            if ($start === $end && $o['start_date'] === $o['end_date'] && !$unit->overlapsWith($otherUnit)) {
                continue;
            }
            throw ServiceException::conflict(sprintf(
                '期間が重なる休暇が既にあります (%s %s〜%s、%s)。',
                $o['type_name'], $o['start_date'], $o['end_date'], $o['status'] === 'pending' ? '申請中' : '承認済み'
            ));
        }
    }

    /** その期間に使える有給の日数 = 期間中ずっと有効な付与の残り − 申請中の有給 */
    public function availableDays(int $userId, string $start, string $end): float
    {
        $halves = 0;
        foreach ($this->grants->forUser($userId) as $g) {
            if ($g['grant_date'] <= $start && $g['expires_on'] >= $end) {
                $halves += LeaveAllocator::toHalves((float) $g['days']) - LeaveAllocator::toHalves((float) $g['used_days']);
            }
        }
        return ($halves - LeaveAllocator::toHalves($this->requests->pendingPaidDays($userId))) / 2;
    }

    /**
     * 残日数のまとめ
     * @return array{remaining:float, pending:float, available:float, expiring:float, next_expiry:?string, grants:list<array<string,mixed>>}
     */
    public function balance(int $userId, ?string $asOf = null): array
    {
        $asOf ??= $this->workplace->businessDate();
        $grants = $this->grants->forUser($userId);
        $remaining = LeaveAllocator::balance($grants, $asOf);
        $pending = $this->requests->pendingPaidDays($userId);
        $soon = (new \DateTimeImmutable($asOf))->modify('+90 days')->format('Y-m-d');
        $expiring = 0.0;
        $next = null;
        foreach ($grants as $g) {
            $left = (float) $g['days'] - (float) $g['used_days'];
            if ($g['grant_date'] <= $asOf && $g['expires_on'] >= $asOf && $left > 0) {
                if ($g['expires_on'] <= $soon) {
                    $expiring += $left;
                }
                $next = $next === null || $g['expires_on'] < $next ? (string) $g['expires_on'] : $next;
            }
        }
        return [
            'remaining' => $remaining, 'pending' => $pending, 'available' => max(0, $remaining - $pending),
            'expiring' => $expiring, 'next_expiry' => $next, 'grants' => $grants,
        ];
    }

    /** 日数の表示: 1.0 → "1"、0.5 → "0.5" */
    public static function days(float $d): string
    {
        return rtrim(rtrim(number_format($d, 1, '.', ''), '0'), '.');
    }
}
