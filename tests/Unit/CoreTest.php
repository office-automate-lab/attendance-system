<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\App;
use App\Core\Csv;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Validator;
use App\Domain\Duration;
use App\Domain\WorkCalendar;
use App\Service\ApprovalPolicy;
use PHPUnit\Framework\TestCase;

final class CoreTest extends TestCase
{
    public function testValidator(): void
    {
        $v = (new Validator([
            'date' => '2026-02-30', 'time' => '24:00', 'n' => '12x', 'half' => '1.3', 'email' => 'a@', 'name' => str_repeat('あ', 51), 'unit' => 'x',
        ]))
            ->date('date', '日付')->time('time', '時刻')->integer('n', 0, 100, '数')->halfStep('half', 0.5, 40, '日数')
            ->email('email')->maxLength('name', 50, '氏名')->in('unit', ['full', 'am'], '単位')->required('missing', '必須項目');
        self::assertSame(['date', 'time', 'n', 'half', 'email', 'name', 'unit', 'missing'], array_keys($v->errors()));

        $ok = (new Validator(['date' => '2028-02-29', 'time' => '23:59', 'n' => '100', 'half' => '1.5']))
            ->date('date', '日付')->time('time', '時刻')->integer('n', 0, 100, '数')->halfStep('half', 0.5, 40, '日数');
        self::assertFalse($ok->fails(), json_encode($ok->errors(), JSON_UNESCAPED_UNICODE));
        self::assertTrue(Validator::isValidMonth('2026-12'));
        self::assertFalse(Validator::isValidMonth('2026-13'));
    }

    public function testTextNormalizesInput(): void
    {
        self::assertSame("a\nb", Validator::text(" a\r\nb\0 "));
        self::assertSame('', Validator::text(['array']));
    }

    public function testCsvEscapesFormulasAndAddsBom(): void
    {
        $csv = Csv::build(['氏名', '値'], [['=cmd()', '-1200'], ['@SUM(A1)', 'a"b']]);
        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        self::assertStringContainsString("\"'=cmd()\",\"-1200\"\r\n", $csv);
        self::assertStringContainsString("\"'@SUM(A1)\",\"a\"\"b\"\r\n", $csv);
    }

    public function testDuration(): void
    {
        self::assertSame('7:05', Duration::format(425));
        self::assertSame('-0:15', Duration::format(-15));
        self::assertSame('7.50', Duration::hours(450));
    }

    public function testWorkCalendar(): void
    {
        $cal = new WorkCalendar([0, 6], ['2026-04-29' => '昭和の日']);
        self::assertTrue($cal->isHoliday('2026-04-04'));
        self::assertTrue($cal->isHoliday('2026-04-29'));
        self::assertFalse($cal->isHoliday('2026-04-30'));
        self::assertSame('昭和の日', $cal->holidayName('2026-04-29'));
        self::assertSame(['2026-04-28', '2026-04-30'], $cal->workingDays('2026-04-28', '2026-04-30'));
    }

    public function testApprovalPolicy(): void
    {
        $admin = ['id' => 1, 'role' => 'admin', 'department_id' => 1];
        $approver = ['id' => 2, 'role' => 'approver', 'department_id' => 2];
        $sameDept = ['id' => 3, 'role' => 'employee', 'department_id' => 2];
        $otherDept = ['id' => 4, 'role' => 'employee', 'department_id' => 3];
        $employee = ['id' => 5, 'role' => 'employee', 'department_id' => 2];

        self::assertTrue(ApprovalPolicy::canDecide($approver, $sameDept));
        self::assertFalse(ApprovalPolicy::canDecide($approver, $otherDept), '他部署は承認できない');
        self::assertFalse(ApprovalPolicy::canDecide($approver, $approver), '自分の申請は承認できない');
        self::assertFalse(ApprovalPolicy::canDecide($admin, $admin), '管理者も自分の申請は承認できない');
        self::assertTrue(ApprovalPolicy::canDecide($admin, $otherDept));
        self::assertFalse(ApprovalPolicy::canDecide($employee, $sameDept), '一般社員は承認できない');
        self::assertSame(['exclude_user_id' => 2, 'department_id' => 2], ApprovalPolicy::approvalScope($approver));
        self::assertSame(['exclude_user_id' => 1], ApprovalPolicy::approvalScope($admin));
        self::assertNull(ApprovalPolicy::departmentScope($admin, null));
        self::assertSame(3, ApprovalPolicy::departmentScope($admin, 3));
        self::assertSame(2, ApprovalPolicy::departmentScope($employee, 3), '一般社員は自部署に固定');
        self::assertFalse(ApprovalPolicy::canViewUser($employee, $sameDept));
        self::assertTrue(ApprovalPolicy::canViewUser($approver, $sameDept));
    }

    /** すべてのルートに権限が設定されていることを確認する (付け忘れで誰でも開ける画面ができないように) */
    public function testEveryRouteDeclaresAccess(): void
    {
        $routes = App::routes()->all();
        self::assertGreaterThan(50, count($routes));
        foreach ($routes as $r) {
            if (str_starts_with($r['path'], '/admin')) {
                self::assertSame(['admin'], $r['roles'], "{$r['method']} {$r['path']} は管理者専用であること");
            }
            if (str_starts_with($r['path'], '/approvals') || str_starts_with($r['path'], '/api/approvals') || str_starts_with($r['path'], '/reports')) {
                self::assertEqualsCanonicalizing(['approver', 'admin'], $r['roles'], "{$r['method']} {$r['path']} は承認者・管理者のみ");
            }
            if (!$r['auth']) {
                self::assertContains($r['path'], ['/login'], "{$r['path']} は未ログインで開ける");
            }
        }
    }

    public function testRouterMatchesIdsOnlyAndReportsMethodMismatch(): void
    {
        $router = App::routes();
        [, $params] = $router->match('GET', '/leaves/12');
        self::assertSame(['id' => '12'], $params);
        try {
            $router->match('GET', '/leaves/abc');
            self::fail('数字以外の ID は 404');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status);
        }
        try {
            $router->match('DELETE', '/login');
            self::fail('メソッド違いは 405');
        } catch (HttpException $e) {
            self::assertSame(405, $e->status);
        }
    }

    public function testJsonBodyIsFlattenedLikeAForm(): void
    {
        self::assertSame(['type' => 'clock_in', 'n' => '2', 'f' => '1'], Request::jsonBody('{"type":"clock_in","n":2,"f":true,"x":null,"a":[1]}'));
        self::assertSame([], Request::jsonBody('not json'));
        self::assertSame([], Request::jsonBody('["a","b"]'), '配列は受け付けない');
        self::assertSame([], Request::jsonBody('{"a":{"b":{"c":{"d":1}}}}'), '深すぎる JSON は捨てる');
    }
}
