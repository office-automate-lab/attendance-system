<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Clock;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Validator;
use App\Domain\AttendanceCalculator;
use App\Repository\AttendanceRepository;
use App\Repository\CorrectionRepository;
use App\Repository\UserRepository;
use PDO;

/** 勤怠修正の申請・承認・却下・取消 */
final class CorrectionService
{
    public const MAX_PAST_DAYS = 92;

    private CorrectionRepository $corrections;
    private UserRepository $users;

    public function __construct(private PDO $pdo, private Workplace $workplace, private AuditLogger $audit)
    {
        $this->corrections = new CorrectionRepository($pdo);
        $this->users = new UserRepository($pdo);
    }

    /**
     * @param array<string,mixed> $user 申請者
     * @param array<string,mixed> $input work_date, clock_in (HH:MM), clock_out (HH:MM), clock_out_next_day, break_minutes, reason
     * @return int 申請 ID
     */
    public function apply(array $user, array $input): int
    {
        $data = [
            'work_date' => Validator::ascii($input['work_date'] ?? ''),
            'clock_in' => Validator::ascii($input['clock_in'] ?? ''),
            'clock_out' => Validator::ascii($input['clock_out'] ?? ''),
            'break_minutes' => Validator::ascii($input['break_minutes'] ?? ''),
            'reason' => Validator::text($input['reason'] ?? ''),
        ];
        $v = (new Validator($data))
            ->date('work_date', '勤務日')
            ->time('clock_in', '出勤時刻')
            ->time('clock_out', '退勤時刻')
            ->integer('break_minutes', 0, 720, '休憩時間 (分)')
            ->required('reason', '修正の理由')
            ->maxLength('reason', 500, '修正の理由');

        $today = $this->workplace->businessDate();
        if (!$v->has('work_date')) {
            $limit = (new \DateTimeImmutable($today))->modify('-' . self::MAX_PAST_DAYS . ' days')->format('Y-m-d');
            if ($data['work_date'] > $today) {
                $v->add('work_date', '未来の日付は申請できません。');
            } elseif ($data['work_date'] < $limit) {
                $v->add('work_date', self::MAX_PAST_DAYS . ' 日より前の勤務は申請できません。管理者に相談してください。');
            }
        }
        $clockIn = $clockOut = null;
        if (!$v->fails()) {
            $clockIn = new \DateTimeImmutable($data['work_date'] . ' ' . $data['clock_in']);
            $clockOut = new \DateTimeImmutable($data['work_date'] . ' ' . $data['clock_out']);
            if (!empty($input['clock_out_next_day'])) {
                $clockOut = $clockOut->modify('+1 day');
            }
            $span = AttendanceCalculator::minutesBetween($clockIn, $clockOut);
            if ($span <= 0) {
                $v->add('clock_out', '退勤は出勤より後の時刻にしてください (日をまたぐ場合は「翌日」にチェック)。');
            } elseif ($span > AttendanceCalculator::MAX_SPAN_MINUTES) {
                $v->add('clock_out', '出勤から退勤までは 24 時間以内にしてください。');
            } elseif ((int) $data['break_minutes'] >= $span) {
                $v->add('break_minutes', '休憩時間は勤務時間より短くしてください。');
            } elseif ($clockOut > Clock::now()) {
                $v->add('clock_out', '未来の時刻は申請できません。');
            }
        }
        if ($v->fails()) {
            throw ServiceException::invalid($v->errors());
        }

        $userId = (int) $user['id'];
        return Database::transaction($this->pdo, function () use ($userId, $data, $clockIn, $clockOut): int {
            $this->users->lock($userId);
            if ($this->corrections->hasPending($userId, $data['work_date'])) {
                throw ServiceException::conflict('この日の修正は既に申請中です。取り消してから申請し直してください。');
            }
            $current = (new AttendanceRepository($this->pdo))->findByUserDate($userId, $data['work_date']);
            $in = $clockIn->format('Y-m-d H:i:s');
            $out = $clockOut->format('Y-m-d H:i:s');
            if ($current !== null && $current['clock_in'] !== null && $current['clock_out'] !== null
                && substr((string) $current['clock_in'], 0, 16) === substr($in, 0, 16)
                && substr((string) $current['clock_out'], 0, 16) === substr($out, 0, 16)
                && (int) $current['break_minutes'] === (int) $data['break_minutes']) {
                throw ServiceException::conflict('現在の勤怠と同じ内容です。変更する項目を入力してください。');
            }
            try {
                $id = $this->corrections->create([
                    'user_id' => $userId, 'work_date' => $data['work_date'], 'clock_in' => $in, 'clock_out' => $out,
                    'break_minutes' => (int) $data['break_minutes'],
                    'before_clock_in' => $current['clock_in'] ?? null, 'before_clock_out' => $current['clock_out'] ?? null,
                    'before_break_minutes' => $current !== null ? (int) $current['break_minutes'] : null,
                    'reason' => $data['reason'],
                ]);
            } catch (\PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) { // 一意制約 (同じ日の申請中は 1 件まで)
                    throw ServiceException::conflict('この日の修正は既に申請中です。');
                }
                throw $e;
            }
            $this->audit->log('correction.apply', 'correction', $id, "勤務日 {$data['work_date']} の修正を申請");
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
        $peek = $this->corrections->find($id);
        if ($peek === null) {
            throw HttpException::notFound();
        }
        $applicant = $this->users->find((int) $peek['user_id']);
        if ($applicant === null || !ApprovalPolicy::canDecide($actor, $applicant)) {
            throw HttpException::forbidden('この申請を承認・却下する権限がありません。');
        }
        Database::transaction($this->pdo, function () use ($actor, $id, $status, $comment, $applicant): void {
            $this->users->lock((int) $applicant['id']);
            $c = $this->corrections->find($id, true);
            if ($c === null || $c['status'] !== 'pending') {
                throw ServiceException::conflict('この申請は既に処理されています。画面を更新してください。');
            }
            if ($status === 'approved') {
                (new AttendanceService($this->pdo, $this->workplace, $this->audit))->applyCorrection(
                    (int) $c['user_id'], (string) $c['work_date'], (string) $c['clock_in'], (string) $c['clock_out'], (int) $c['break_minutes']
                );
            }
            $this->corrections->decide($id, $status, (int) $actor['id'], $comment);
            $this->audit->log(
                $status === 'approved' ? 'correction.approve' : 'correction.reject',
                'correction',
                $id,
                sprintf('%s さんの %s の勤怠修正を%s', $applicant['name'], $c['work_date'], $status === 'approved' ? '承認' : '却下'),
                $actor
            );
        });
    }

    /** 本人が申請中の修正を取り消す @param array<string,mixed> $actor */
    public function cancel(array $actor, int $id): void
    {
        Database::transaction($this->pdo, function () use ($actor, $id): void {
            $this->users->lock((int) $actor['id']);
            $c = $this->corrections->find($id, true);
            if ($c === null || (int) $c['user_id'] !== (int) $actor['id']) {
                throw HttpException::notFound();
            }
            if ($c['status'] !== 'pending') {
                throw ServiceException::conflict('申請中の修正だけを取り消せます。');
            }
            $this->corrections->cancel($id);
            $this->audit->log('correction.cancel', 'correction', $id, "勤務日 {$c['work_date']} の修正申請を取消", $actor);
        });
    }
}
