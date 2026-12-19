<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;

final class LeaveFlowTest extends DatabaseTestCase
{
    /** @return array<string,string> */
    private function input(string $start, ?string $end = null, string $unit = 'full', string $type = '年次有給休暇', string $reason = ''): array
    {
        return ['leave_type_id' => (string) $this->typeId($type), 'unit' => $unit, 'start_date' => $start, 'end_date' => $end ?? $start, 'reason' => $reason];
    }

    private function apply(string $who, array $input): int
    {
        $this->login($who);
        return $this->leaves()->apply($this->u[$who], $input);
    }

    public function testApplyApproveAndCancelKeepBalanceConsistent(): void
    {
        $old = $this->grant('employee', 2, '2025-04-01');   // 2027-03-31 失効 (先に使う)
        $new = $this->grant('employee', 11, '2026-04-01');
        $userId = (int) $this->u['employee']['id'];

        // 6/15 (月) 〜 6/19 (金) = 5 日。申請中は残日数を予約する
        $id = $this->apply('employee', $this->input('2026-06-15', '2026-06-19'));
        self::assertSame('5.0', (string) $this->scalar('SELECT days FROM leave_requests WHERE id = ?', [$id]));
        $b = $this->leaves()->balance($userId);
        self::assertSame([13.0, 5.0, 8.0], [$b['remaining'], $b['pending'], $b['available']]);

        $this->login('approver');
        $this->leaves()->approve($this->u['approver'], $id, '');
        self::assertSame(['2.0', '3.0'], [
            (string) $this->scalar('SELECT used_days FROM leave_grants WHERE id = ?', [$old]),
            (string) $this->scalar('SELECT used_days FROM leave_grants WHERE id = ?', [$new]),
        ], '期限の近い付与から消化する');
        $b = $this->leaves()->balance($userId);
        self::assertSame([8.0, 0.0, 8.0], [$b['remaining'], $b['pending'], $b['available']]);

        // 開始日より前なら本人が取り消せる。使った日数は元の付与に戻る
        $this->login('employee');
        $this->leaves()->cancel($this->u['employee'], $id);
        self::assertSame('0.0', (string) $this->scalar('SELECT SUM(used_days) FROM leave_grants WHERE user_id = ?', [$userId]));
        self::assertSame('0', (string) $this->scalar('SELECT COUNT(*) FROM leave_usages'));
        self::assertSame('cancelled', (string) $this->scalar('SELECT status FROM leave_requests WHERE id = ?', [$id]));
    }

    public function testInsufficientBalanceIncludingPending(): void
    {
        $this->grant('employee', 3);
        $this->apply('employee', $this->input('2026-06-15', '2026-06-16'));
        $this->assertFails(409, fn () => $this->apply('employee', $this->input('2026-06-22', '2026-06-23')), '申請中の 2 日を含めると足りない');
        $this->apply('employee', $this->input('2026-06-22', '2026-06-22'));
        $this->assertFails(409, fn () => $this->apply('employee', $this->input('2026-06-24', unit: 'am')), '残り 0');
        // 無給の欠勤・特別休暇は残日数を使わない
        $this->apply('employee', $this->input('2026-06-24', type: '欠勤', reason: '体調不良'));
        $this->apply('employee', $this->input('2026-06-25', type: '慶弔休暇', reason: '親族の法事'));
        self::assertSame('4', (string) $this->scalar('SELECT COUNT(*) FROM leave_requests'));
    }

    public function testOverlapRules(): void
    {
        $this->grant('employee', 10);
        $this->apply('employee', $this->input('2026-06-15', '2026-06-17'));
        $this->assertFails(409, fn () => $this->apply('employee', $this->input('2026-06-17', '2026-06-18')), '期間が重なる');
        $this->apply('employee', $this->input('2026-06-18', unit: 'am'));
        $this->apply('employee', $this->input('2026-06-18', unit: 'pm'));
        $this->assertFails(409, fn () => $this->apply('employee', $this->input('2026-06-18', unit: 'pm')), '同じ午後半休');
        // 取り消した申請とは重なってよい
        $this->login('employee');
        $id = (int) $this->scalar("SELECT id FROM leave_requests WHERE start_date = '2026-06-15'");
        $this->leaves()->cancel($this->u['employee'], $id);
        $this->apply('employee', $this->input('2026-06-16'));
        self::assertSame('2.0', (string) $this->scalar("SELECT SUM(days) FROM leave_requests WHERE status = 'pending'"));
    }

    public function testValidation(): void
    {
        $this->grant('employee', 10);
        $this->assertFails(422, fn () => $this->apply('employee', $this->input('2026-06-13', '2026-06-14')), '休日だけ (0 日)');
        $this->assertFails(422, fn () => $this->apply('employee', $this->input('2026-06-15', unit: 'am', type: '慶弔休暇', reason: 'x')), '半休を使えない種類');
        $this->assertFails(422, fn () => $this->apply('employee', $this->input('2026-06-15', type: '特別休暇 (その他)')), '特別休暇は理由必須');
        $this->assertFails(422, fn () => $this->apply('employee', $this->input('2026-06-15', '2026-07-31')), '31 日超');
        $this->assertFails(422, fn () => $this->apply('employee', $this->input('2026-04-01')), '60 日より前');
        $this->assertFails(422, fn () => $this->apply('employee', $this->input('2026-06-15', '2026-06-12')), '終了日が開始日より前');
        $this->assertFails(422, fn () => $this->apply('employee', ['leave_type_id' => '999'] + $this->input('2026-06-15')), '存在しない種類');
    }

    public function testApprovalPermissionsAndDoubleDecision(): void
    {
        $this->grant('employee', 10);
        $this->grant('approver', 10);
        $id = $this->apply('employee', $this->input('2026-06-15'));
        $this->assertFails(403, fn () => $this->leaves()->approve($this->u['devApprover'], $id), '他部署の承認者');
        $this->assertFails(403, fn () => $this->leaves()->approve($this->u['colleague'], $id), '一般社員');
        $this->assertFails(403, fn () => $this->leaves()->approve($this->u['employee'], $id), '本人');
        $this->assertFails(422, fn () => $this->leaves()->reject($this->u['approver'], $id, ''), '却下は理由必須');
        $this->leaves()->reject($this->u['approver'], $id, '繁忙期のため');
        $this->assertFails(409, fn () => $this->leaves()->approve($this->u['admin'], $id), '処理済み');
        self::assertSame('0', (string) $this->scalar('SELECT COUNT(*) FROM leave_usages'), '却下では消化しない');

        $own = $this->apply('approver', $this->input('2026-06-15'));
        $this->assertFails(403, fn () => $this->leaves()->approve($this->u['approver'], $own), '承認者が自分の申請を承認');
        $this->leaves()->approve($this->u['admin'], $own);
        self::assertSame('approved', (string) $this->scalar('SELECT status FROM leave_requests WHERE id = ?', [$own]));
    }

    public function testCancelRules(): void
    {
        $this->grant('employee', 10);
        $id = $this->apply('employee', $this->input('2026-06-11'));
        $this->leaves()->approve($this->u['approver'], $id);
        Clock::freeze('2026-06-11 09:00:00');
        $this->assertFails(409, fn () => $this->leaves()->cancel($this->u['employee'], $id), '開始日を過ぎた承認済み');
        $this->assertFails(403, fn () => $this->leaves()->cancel($this->u['approver'], $id), '承認者は他人の休暇を取り消せない');
        $this->leaves()->cancel($this->u['admin'], $id);
        self::assertSame('0.0', (string) $this->scalar('SELECT SUM(used_days) FROM leave_grants'));
        $this->assertFails(409, fn () => $this->leaves()->cancel($this->u['admin'], $id), '二重の取消');
    }

    public function testApproveFailsWhenGrantExpiredMeanwhile(): void
    {
        // 申請後に付与が失効したケース (期限 6/12 の付与で 6/15 を申請することはできないが、期限を後から短くした場合など)
        $g = $this->grant('employee', 1, '2026-04-01');
        $id = $this->apply('employee', $this->input('2026-06-15'));
        $this->pdo->prepare("UPDATE leave_grants SET expires_on = '2026-06-12' WHERE id = ?")->execute([$g]);
        $this->assertFails(409, fn () => $this->leaves()->approve($this->u['approver'], $id));
        self::assertSame('pending', (string) $this->scalar('SELECT status FROM leave_requests WHERE id = ?', [$id]), '失敗したら何も変わらない');
    }
}
