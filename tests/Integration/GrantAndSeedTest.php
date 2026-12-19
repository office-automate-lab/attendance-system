<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Support\DemoSeeder;

final class GrantAndSeedTest extends DatabaseTestCase
{
    public function testAutoGrantIsIdempotent(): void
    {
        $made = $this->grants()->runAuto($this->u['admin'], '2026-06-10');
        self::assertNotEmpty($made);
        // 営業 二郎 (2025-04-01 入社) は 6 か月の 10 日だけ
        $mine = array_values(array_filter($made, fn ($g) => $g['user_id'] === (int) $this->u['colleague']['id']));
        self::assertSame([[6, '2025-10-01', '2027-09-30', 10.0]], array_map(fn ($g) => [$g['service_months'], $g['grant_date'], $g['expires_on'], $g['days']], $mine));
        // 失効済みの段階は作らない (2012 年入社の承認者は有効な 2 件だけ)
        self::assertSame('2', (string) $this->scalar('SELECT COUNT(*) FROM leave_grants WHERE user_id = ?', [$this->u['approver']['id']]));
        self::assertSame([], $this->grants()->runAuto($this->u['admin'], '2026-06-10'), '2 回目は何も付与しない');
        self::assertSame('1', (string) $this->scalar("SELECT COUNT(*) FROM audit_logs WHERE action = 'grant.auto' AND summary LIKE '%(0 件)'"));
    }

    public function testManualGrantValidation(): void
    {
        $this->assertFails(422, fn () => $this->grants()->manual($this->u['admin'], ['user_id' => (string) $this->u['employee']['id'], 'days' => '0.3', 'grant_date' => '2026-06-10', 'note' => 'x']), '0.5 日単位');
        $this->assertFails(422, fn () => $this->grants()->manual($this->u['admin'], ['user_id' => '999', 'days' => '1', 'grant_date' => '2026-06-10', 'note' => 'x']), '存在しない社員');
        $this->assertFails(422, fn () => $this->grants()->manual($this->u['admin'], ['user_id' => (string) $this->u['employee']['id'], 'days' => '1', 'grant_date' => '2026-06-10', 'note' => '']), '理由なし');
        $id = $this->grants()->manual($this->u['admin'], ['user_id' => (string) $this->u['employee']['id'], 'days' => '1.5', 'grant_date' => '2026-06-10', 'note' => '中途入社の調整']);
        self::assertSame('2028-06-09', (string) $this->scalar('SELECT expires_on FROM leave_grants WHERE id = ?', [$id]));
    }

    public function testDemoSeederProducesConsistentData(): void
    {
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['leave_grants', 'audit_logs', 'users', 'departments'] as $t) {
            $this->pdo->exec("DELETE FROM {$t}");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        Clock::freeze('2026-12-18 20:00:00'); // 金曜の夜
        $seeder = new DemoSeeder($this->pdo, '2026-12-18');
        self::assertTrue($seeder->isEmpty());
        $result = $seeder->run();
        self::assertFalse($seeder->isEmpty());
        self::assertSame('2026-12-18 20:00:00', Clock::frozenAt(), '投入後は元の (固定した) 時刻に戻す');
        self::assertSame('0', (string) $this->scalar("SELECT COUNT(*) FROM attendance_records WHERE clock_in > :a OR clock_out > :b", ['a' => '2026-12-18 20:00:00', 'b' => '2026-12-18 20:00:00']), '現在より後の打刻は作らない');
        self::assertSame('0', (string) $this->scalar("SELECT COUNT(*) FROM audit_logs WHERE created_at > :n", ['n' => '2026-12-18 20:00:00']), '監査ログも現在より後にならない');
        self::assertSame(14, $result['users']);
        self::assertGreaterThan(500, $result['attendance_records']);

        // デモ用アカウントでログインできる
        foreach (DemoSeeder::ACCOUNTS as $email) {
            $hash = (string) $this->scalar('SELECT password_hash FROM users WHERE email = ? AND is_active = 1', [$email]);
            self::assertTrue(password_verify(DemoSeeder::PASSWORD, $hash), $email);
        }
        // 承認済みの有給は、消化の記録と付与の使用日数が一致する
        self::assertSame(
            (string) $this->scalar("SELECT SUM(r.days) FROM leave_requests r JOIN leave_types t ON t.id = r.leave_type_id WHERE r.status = 'approved' AND t.category = 'paid'"),
            (string) $this->scalar('SELECT SUM(days) FROM leave_usages')
        );
        self::assertSame((string) $this->scalar('SELECT SUM(days) FROM leave_usages'), (string) $this->scalar('SELECT SUM(used_days) FROM leave_grants'));
        self::assertSame('0', (string) $this->scalar('SELECT COUNT(*) FROM leave_grants WHERE used_days > days'));
        // 承認者の画面に出る申請中のデータがある
        self::assertGreaterThan(0, (int) $this->scalar("SELECT COUNT(*) FROM leave_requests WHERE status = 'pending'"));
        self::assertGreaterThan(0, (int) $this->scalar("SELECT COUNT(*) FROM attendance_corrections WHERE status = 'pending'"));
        // 未来の日時の監査ログを作らない
        self::assertSame('0', (string) $this->scalar("SELECT COUNT(*) FROM audit_logs WHERE created_at > '2026-12-18 20:00:00'"));
        // 一般社員のデモアカウントは前営業日の退勤漏れがある (勤怠修正のデモ用)
        $employee = (int) $this->scalar('SELECT id FROM users WHERE email = ?', ['employee@example.com']);
        self::assertSame('2026-12-17', $this->attendance()->state($employee)['missing_clock_out_date']);
    }
}
