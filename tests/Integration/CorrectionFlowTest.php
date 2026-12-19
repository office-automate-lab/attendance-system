<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Repository\AttendanceRepository;

final class CorrectionFlowTest extends DatabaseTestCase
{
    /** @return array<string,string> */
    private static function input(string $date = '2026-06-09', string $in = '09:00', string $out = '20:00', string $break = '60'): array
    {
        return ['work_date' => $date, 'clock_in' => $in, 'clock_out' => $out, 'break_minutes' => $break, 'reason' => '退勤の打刻を忘れたため'];
    }

    public function testApproveReflectsAttendance(): void
    {
        $userId = (int) $this->u['employee']['id'];
        Clock::freeze('2026-06-09 09:02:00');
        $this->login('employee');
        $this->attendance()->punch($userId, 'clock_in');
        Clock::freeze('2026-06-10 10:00:00');

        $id = $this->corrections()->apply($this->u['employee'], self::input());
        $row = $this->pdo->query("SELECT * FROM attendance_corrections WHERE id = {$id}")->fetch();
        self::assertSame('2026-06-09 09:02:00', $row['before_clock_in'], '修正前の値を残す');
        self::assertNull($row['before_clock_out']);

        $this->login('approver');
        $this->corrections()->approve($this->u['approver'], $id, '確認しました');
        $r = (new AttendanceRepository($this->pdo))->findByUserDate($userId, '2026-06-09');
        self::assertSame(['2026-06-09 09:00:00', '2026-06-09 20:00:00', 600, 120, 'correction'], [
            $r['clock_in'], $r['clock_out'], (int) $r['work_minutes'], (int) $r['overtime_minutes'], $r['source'],
        ]);
        self::assertNull($this->attendance()->state($userId)['missing_clock_out_date'], '退勤漏れの警告が消える');
        $this->assertFails(409, fn () => $this->corrections()->approve($this->u['approver'], $id), '二重の承認');
    }

    public function testCreatesRecordForDayWithoutPunches(): void
    {
        $this->login('employee');
        $id = $this->corrections()->apply($this->u['employee'], self::input('2026-06-08', '22:00', '06:00', '60') + ['clock_out_next_day' => '1']);
        $this->login('admin');
        $this->corrections()->approve($this->u['admin'], $id);
        $r = (new AttendanceRepository($this->pdo))->findByUserDate((int) $this->u['employee']['id'], '2026-06-08');
        self::assertSame('2026-06-09 06:00:00', $r['clock_out']);
        self::assertSame(420, (int) $r['work_minutes']);
    }

    public function testOnlyOnePendingPerDay(): void
    {
        $this->login('employee');
        $id = $this->corrections()->apply($this->u['employee'], self::input());
        $this->assertFails(409, fn () => $this->corrections()->apply($this->u['employee'], self::input(out: '21:00')), '同じ日の二重申請');
        $this->corrections()->cancel($this->u['employee'], $id);
        $this->corrections()->apply($this->u['employee'], self::input(out: '21:00'));
        self::assertSame('1', (string) $this->scalar("SELECT COUNT(*) FROM attendance_corrections WHERE status = 'pending'"));
    }

    public function testValidation(): void
    {
        $this->login('employee');
        $this->assertFails(422, fn () => $this->corrections()->apply($this->u['employee'], self::input('2026-06-11')), '未来の日付');
        $this->assertFails(422, fn () => $this->corrections()->apply($this->u['employee'], self::input('2026-03-01')), '92 日より前');
        $this->assertFails(422, fn () => $this->corrections()->apply($this->u['employee'], self::input(out: '08:00')), '退勤が出勤より前');
        $this->assertFails(422, fn () => $this->corrections()->apply($this->u['employee'], self::input(break: '700')), '休憩が勤務より長い');
        $this->assertFails(422, fn () => $this->corrections()->apply($this->u['employee'], ['reason' => ''] + self::input()), '理由なし');
        $this->assertFails(422, fn () => $this->corrections()->apply($this->u['employee'], self::input('2026-06-10', '09:00', '18:00')), '現在より後の退勤');
    }

    public function testApprovalPermissions(): void
    {
        $this->login('employee');
        $id = $this->corrections()->apply($this->u['employee'], self::input());
        $this->assertFails(403, fn () => $this->corrections()->approve($this->u['devApprover'], $id), '他部署の承認者');
        $this->assertFails(403, fn () => $this->corrections()->approve($this->u['colleague'], $id), '一般社員');
        $this->assertFails(422, fn () => $this->corrections()->reject($this->u['approver'], $id, ' '), '却下の理由なし');
        $this->assertFails(404, fn () => $this->corrections()->cancel($this->u['colleague'], $id), '他人の申請は取り消せない');
        $this->corrections()->reject($this->u['approver'], $id, '時刻の根拠を確認してください');
        self::assertSame('rejected', (string) $this->scalar('SELECT status FROM attendance_corrections WHERE id = ?', [$id]));
        self::assertNull((new AttendanceRepository($this->pdo))->findByUserDate((int) $this->u['employee']['id'], '2026-06-09'), '却下は勤怠に反映しない');
    }

    public function testApproverCannotApproveOwnRequest(): void
    {
        $this->login('approver');
        $id = $this->corrections()->apply($this->u['approver'], self::input());
        $this->assertFails(403, fn () => $this->corrections()->approve($this->u['approver'], $id), '自分の申請');
        $this->corrections()->approve($this->u['admin'], $id);
        self::assertSame('approved', (string) $this->scalar('SELECT status FROM attendance_corrections WHERE id = ?', [$id]));
    }
}
