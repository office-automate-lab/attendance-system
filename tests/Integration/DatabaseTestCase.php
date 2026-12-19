<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Config;
use App\Core\Database;
use App\Repository\DepartmentRepository;
use App\Repository\LeaveGrantRepository;
use App\Repository\UserRepository;
use App\Service\AttendanceService;
use App\Service\AuditLogger;
use App\Service\CorrectionService;
use App\Service\GrantService;
use App\Service\LeaveService;
use App\Service\ServiceException;
use App\Service\Workplace;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * テスト用データベース (DB_TEST_NAME) を使う結合テストの基底クラス。
 * 各テストの前にテーブルを作り直すので、アプリ用 DB には触れない。
 * 時刻は Clock::freeze で固定する (既定: 2026-06-10 水曜 10:00)。
 */
abstract class DatabaseTestCase extends TestCase
{
    private static bool $fresh = false;
    protected PDO $pdo;
    protected Workplace $workplace;
    protected AuditLogger $audit;
    /** @var array<string,array<string,mixed>> */
    protected array $u = [];

    protected function setUp(): void
    {
        $name = Config::get('DB_TEST_NAME', 'attendance_test');
        if ($name === Config::get('DB_NAME')) {
            self::fail('DB_TEST_NAME が DB_NAME と同じです。アプリのデータを消さないため中止します。');
        }
        try {
            $this->pdo = Database::connect($name);
        } catch (\PDOException $e) {
            self::markTestSkipped('テスト用 DB に接続できません: ' . $e->getMessage());
        }
        // 最初の 1 回だけテーブルを作り直し、以降はデータだけ消す (テーブルの作り直しは遅いため)
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $t = '`' . str_replace('`', '', (string) $table) . '`';
            $this->pdo->exec(self::$fresh ? "DELETE FROM {$t}" : "DROP TABLE {$t}");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        Database::migrate($this->pdo); // 初期データ (休暇種別・付与ルール・祝日・設定) も入れ直す
        self::$fresh = true;
        Database::setConnection($this->pdo);
        $this->workplace = new Workplace($this->pdo);
        $this->audit = new AuditLogger($this->pdo);
        Clock::freeze('2026-06-10 10:00:00');
        $this->createPeople();
    }

    protected function tearDown(): void
    {
        Clock::freeze(null);
        Auth::setUser(null);
        Database::setConnection(null);
    }

    /** 営業部: 承認者・社員 2 名、開発部: 承認者・社員、管理者 (総務部) */
    private function createPeople(): void
    {
        $dept = new DepartmentRepository($this->pdo);
        $ids = ['総務部' => $dept->create('総務部', 10), '営業部' => $dept->create('営業部', 20), '開発部' => $dept->create('開発部', 30)];
        $users = new UserRepository($this->pdo);
        $people = [
            'admin' => ['A001', '管理 花子', 'admin', '総務部', '2015-04-01'],
            'approver' => ['S001', '営業 部長', 'approver', '営業部', '2012-04-01'],
            'employee' => ['S002', '営業 一郎', 'employee', '営業部', '2024-04-01'],
            'colleague' => ['S003', '営業 二郎', 'employee', '営業部', '2025-04-01'],
            'devApprover' => ['D001', '開発 部長', 'approver', '開発部', '2016-04-01'],
            'developer' => ['D002', '開発 三郎', 'employee', '開発部', '2023-04-01'],
        ];
        foreach ($people as $key => [$code, $name, $role, $d, $hire]) {
            $id = $users->create([
                'employee_code' => $code, 'name' => $name, 'name_kana' => '', 'email' => strtolower($key) . '@example.com',
                'role' => $role, 'department_id' => $ids[$d], 'hire_date' => $hire,
            ], 'test-pass-1234');
            $this->u[$key] = (array) $users->find($id);
        }
    }

    protected function login(string $key): void
    {
        Auth::setUser($this->u[$key]);
    }

    protected function grant(string $key, float $days, string $grantDate = '2026-04-01', ?string $expires = null): int
    {
        return (new LeaveGrantRepository($this->pdo))->create([
            'user_id' => (int) $this->u[$key]['id'], 'grant_date' => $grantDate,
            'expires_on' => $expires ?? (new \DateTimeImmutable($grantDate))->modify('+2 years -1 day')->format('Y-m-d'),
            'days' => $days, 'kind' => 'manual', 'service_months' => null, 'note' => 'テスト', 'created_by' => null,
        ]);
    }

    protected function attendance(): AttendanceService
    {
        return new AttendanceService($this->pdo, $this->workplace, $this->audit);
    }

    protected function leaves(): LeaveService
    {
        return new LeaveService($this->pdo, $this->workplace, $this->audit);
    }

    protected function corrections(): CorrectionService
    {
        return new CorrectionService($this->pdo, $this->workplace, $this->audit);
    }

    protected function grants(): GrantService
    {
        return new GrantService($this->pdo, $this->workplace, $this->audit);
    }

    protected function typeId(string $name): int
    {
        $st = $this->pdo->prepare('SELECT id FROM leave_types WHERE name = ?');
        $st->execute([$name]);
        return (int) $st->fetchColumn();
    }

    protected function scalar(string $sql, array $params = []): mixed
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchColumn();
    }

    /** 例外の HTTP ステータス相当 (ServiceException / HttpException) を確認する */
    protected function assertFails(int $status, callable $fn, string $message = ''): void
    {
        try {
            $fn();
        } catch (ServiceException $e) {
            self::assertSame($status, $e->status, $message . ' / ' . $e->getMessage());
            return;
        } catch (\App\Core\HttpException $e) {
            self::assertSame($status, $e->status, $message . ' / ' . $e->getMessage());
            return;
        }
        self::fail("失敗するはずの操作が成功しました: {$message}");
    }
}
