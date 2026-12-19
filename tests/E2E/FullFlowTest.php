<?php

declare(strict_types=1);

namespace Tests\E2E;

use App\Core\Config;
use App\Core\Database;
use App\Service\Workplace;
use App\Support\DemoSeeder;
use PHPUnit\Framework\TestCase;

/**
 * 起動中のサーバーに HTTP でアクセスし、画面と同じ操作を通しで行う (composer test:e2e)。
 *   管理者が社員を登録・有給を付与 → 社員が打刻・勤怠修正・休暇を申請 → 承認者が API で承認/却下
 *   → 残日数と勤怠に反映 → 管理者が一覧・CSV・監査ログを確認 → 無効化でセッションが切れる
 * あわせて未ログイン・CSRF・権限・XSS・二重打刻を確認する。
 * 注意: デモ用 DB (DB_NAME) にデータを追加する。デモデータの 3 アカウントを使う。
 */
final class FullFlowTest extends TestCase
{
    private string $base;
    /** @var array<string,string> 利用者ごとの Cookie ファイル */
    private array $jars = [];
    private string $who = 'guest';

    protected function setUp(): void
    {
        $this->base = rtrim(Config::get('APP_URL', 'http://localhost') ?? 'http://localhost', '/');
        $probe = @file_get_contents($this->base . '/login');
        if ($probe === false) {
            self::markTestSkipped("サーバー {$this->base} に接続できません");
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->jars as $jar) {
            @unlink($jar);
        }
    }

    private function as(string $who): self
    {
        $this->who = $who;
        $this->jars[$who] ??= (string) tempnam(sys_get_temp_dir(), 'e2e');
        return $this;
    }

    /**
     * @param array<string,string> $fields
     * @param array<string,string> $headers
     * @return array{status:int, headers:string, body:string, location:?string, json:mixed}
     */
    private function request(string $method, string $path, array $fields = [], array $headers = []): array
    {
        $jar = $this->jars[$this->who] ??= (string) tempnam(sys_get_temp_dir(), 'e2e');
        $ch = curl_init($this->base . $path);
        $h = [];
        foreach ($headers as $k => $v) {
            $h[] = "{$k}: {$v}";
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $jar,
            CURLOPT_COOKIEFILE => $jar,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $h,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, ($headers['Content-Type'] ?? '') === 'application/json' ? json_encode($fields) : http_build_query($fields));
        }
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $head = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);
        preg_match('/^Location:\s*(\S+)/mi', $head, $m);
        return ['status' => $status, 'headers' => $head, 'body' => $body, 'location' => $m[1] ?? null, 'json' => json_decode($body, true)];
    }

    /** フォームの CSRF トークン */
    private function token(string $path = '/'): string
    {
        $res = $this->request('GET', $path);
        self::assertSame(200, $res['status'], "GET {$path} ({$this->who})");
        self::assertMatchesRegularExpression('/<meta name="csrf-token" content="([0-9a-f]{64})"|name="_token" value="([0-9a-f]{64})"/', $res['body']);
        preg_match('/name="_token" value="([0-9a-f]{64})"|<meta name="csrf-token" content="([0-9a-f]{64})"/', $res['body'], $m);
        return $m[1] !== '' ? $m[1] : $m[2];
    }

    /** @param array<string,string> $fields */
    private function post(string $path, array $fields, string $tokenFrom = '/'): array
    {
        return $this->request('POST', $path, $fields + ['_token' => $this->token($tokenFrom)]);
    }

    /** @param array<string,string> $fields */
    private function api(string $path, array $fields = []): array
    {
        return $this->request('POST', $path, $fields, ['X-CSRF-Token' => $this->token('/'), 'Accept' => 'application/json']);
    }

    private function login(string $email, string $password): void
    {
        $res = $this->request('POST', '/login', ['email' => $email, 'password' => $password, '_token' => $this->token('/login')]);
        self::assertSame(303, $res['status'], "{$email} でログイン");
        self::assertSame('/', parse_url((string) $res['location'], PHP_URL_PATH));
    }

    private function flash(array $res): string
    {
        self::assertSame(303, $res['status'], substr(strip_tags($res['body']), 0, 500));
        $page = $this->request('GET', (string) parse_url((string) $res['location'], PHP_URL_PATH) . (parse_url((string) $res['location'], PHP_URL_QUERY) ? '?' . parse_url((string) $res['location'], PHP_URL_QUERY) : ''));
        preg_match_all('/<span class="toast-message">([^<]*)<\/span>/', $page['body'], $m);
        return html_entity_decode(implode(' / ', $m[1]));
    }

    /** 今日から $offset 日以上先の最初の営業日 */
    private static function workday(int $offset, int $direction = 1): string
    {
        $cal = (new Workplace(Database::connection()))->calendar();
        $d = new \DateTimeImmutable("today {$offset} days");
        while ($cal->isHoliday($d->format('Y-m-d'))) {
            $d = $d->modify(($direction > 0 ? '+' : '-') . '1 day');
        }
        return $d->format('Y-m-d');
    }

    private static function nextWorkday(string $date): string
    {
        $cal = (new Workplace(Database::connection()))->calendar();
        $d = (new \DateTimeImmutable($date))->modify('+1 day');
        while ($cal->isHoliday($d->format('Y-m-d'))) {
            $d = $d->modify('+1 day');
        }
        return $d->format('Y-m-d');
    }

    public function testGuestAndSecurityHeaders(): void
    {
        $this->as('guest');
        $res = $this->request('GET', '/');
        self::assertMatchesRegularExpression('/Set-Cookie: ATTSESSID=[^;]+;[^\r\n]*HttpOnly/i', $res['headers'], 'セッション Cookie は HttpOnly');
        self::assertMatchesRegularExpression('/Set-Cookie: ATTSESSID=[^\r\n]*SameSite=Lax/i', $res['headers']);
        self::assertSame(303, $res['status']);
        self::assertStringEndsWith('/login', (string) $res['location']);

        $api = $this->request('GET', '/api/me', [], ['Accept' => 'application/json']);
        self::assertSame(401, $api['status']);
        self::assertFalse($api['json']['ok']);

        $login = $this->request('GET', '/login');
        self::assertMatchesRegularExpression("/Content-Security-Policy: [^\r\n]*script-src 'self'/i", $login['headers']);
        self::assertMatchesRegularExpression('/X-Content-Type-Options: nosniff/i', $login['headers']);

        $noToken = $this->request('POST', '/login', ['email' => DemoSeeder::ACCOUNTS['システム管理者'], 'password' => DemoSeeder::PASSWORD]);
        self::assertSame(419, $noToken['status'], 'CSRF トークンなしは 419');
        self::assertMatchesRegularExpression('/^HTTP\/1\.[01] 419 /m', $noToken['headers'], 'Apache でも返せるよう理由句付き');

        // デモ用アカウントを繰り返しの実行でロックしないよう、未登録のアドレスで確認する (登録の有無は分からないメッセージ)
        $wrong = $this->request('POST', '/login', ['email' => 'nobody-' . bin2hex(random_bytes(3)) . '@example.com', 'password' => 'wrong-password-1', '_token' => $this->token('/login')]);
        self::assertSame(422, $wrong['status']);
        self::assertStringContainsString('メールアドレスまたはパスワードが正しくありません', $wrong['body']);
    }

    public function testFullFlow(): void
    {
        $suffix = bin2hex(random_bytes(3));
        $email = "e2e-{$suffix}@example.com";
        $password = 'E2eTestPass1';
        $xssName = 'テスト<script>alert(1)</script>' . $suffix;

        // ---- 管理者: 営業部に社員を登録し、有給を 5 日付与 ----
        $this->as('admin')->login(DemoSeeder::ACCOUNTS['システム管理者'], DemoSeeder::PASSWORD);
        $form = $this->request('GET', '/admin/users/new');
        self::assertMatchesRegularExpression('/<option value="(\d+)"[^>]*>営業部<\/option>/', $form['body']);
        preg_match('/<option value="(\d+)"[^>]*>営業部<\/option>/', $form['body'], $m);
        $sales = $m[1];
        $res = $this->post('/admin/users', [
            'employee_code' => 'E2E-' . $suffix, 'name' => $xssName, 'name_kana' => 'てすと', 'email' => $email, 'role' => 'employee',
            'department_id' => $sales, 'hire_date' => (new \DateTimeImmutable('-1 year'))->format('Y-m-d'), 'password' => $password,
        ], '/admin/users/new');
        self::assertSame(303, $res['status'], strip_tags(substr($res['body'], 0, 2000)));
        self::assertMatchesRegularExpression('#/admin/users/(\d+)/edit#', (string) $res['location']);
        preg_match('#/admin/users/(\d+)/edit#', (string) $res['location'], $m);
        $userId = $m[1];

        $list = $this->request('GET', '/admin/users?keyword=' . $suffix);
        self::assertStringNotContainsString('<script>alert(1)</script>', $list['body'], 'XSS: 氏名はエスケープして表示');
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $list['body']);

        $res = $this->post('/admin/leave-grants/manual', ['user_id' => $userId, 'days' => '5', 'grant_date' => (new \DateTimeImmutable('-1 day'))->format('Y-m-d'), 'note' => 'E2E テスト'], '/admin/leave-grants');
        self::assertStringContainsString('付与しました', $this->flash($res));

        // ---- 社員: 権限のない画面・API は 403 ----
        $this->as('employee')->login($email, $password);
        self::assertSame(403, $this->request('GET', '/admin/users')['status']);
        self::assertSame(403, $this->request('GET', '/approvals')['status']);
        self::assertSame(403, $this->api('/api/approvals/leaves/1/approve')['status']);
        $noCsrf = $this->request('POST', '/api/attendance/punch', ['type' => 'clock_in'], ['Accept' => 'application/json']);
        self::assertSame(419, $noCsrf['status'], 'API も CSRF トークンが必要');
        self::assertFalse($noCsrf['json']['ok']);

        // ---- 社員: 打刻 (二重打刻は 409) ----
        $punch = $this->api('/api/attendance/punch', ['type' => 'clock_in']);
        self::assertSame(200, $punch['status'], $punch['body']);
        self::assertSame('working', $punch['json']['data']['status']);
        // JSON の本文でも同じように受け付ける
        $again = $this->request('POST', '/api/attendance/punch', ['type' => 'clock_in'], ['X-CSRF-Token' => $this->token('/'), 'Content-Type' => 'application/json']);
        self::assertSame(409, $again['status']);
        self::assertSame('conflict', $again['json']['error']['code']);
        $bad = $this->api('/api/attendance/punch', ['type' => 'nap']);
        self::assertSame(422, $bad['status']);
        self::assertSame(200, $this->request('GET', '/api/attendance/today')['status']);

        // ---- 社員: 前営業日の勤怠修正と、有給 2 日の申請 ----
        $past = self::workday(-1, -1);
        $res = $this->post('/corrections', ['work_date' => $past, 'clock_in' => '09:00', 'clock_out' => '19:30', 'break_minutes' => '60', 'reason' => '打刻を忘れたため'], '/corrections/new');
        self::assertStringContainsString('申請しました', $this->flash($res));
        $start = self::workday(14);
        $end = self::nextWorkday($start);
        $form = $this->request('GET', '/leaves/new')['body'];
        self::assertMatchesRegularExpression('/value="(\d+)" data-category="paid"/', $form);
        preg_match('/value="(\d+)" data-category="paid"/', $form, $m);
        $paid = $m[1];
        $res = $this->post('/leaves', ['leave_type_id' => $paid, 'unit' => 'full', 'start_date' => $start, 'end_date' => $end, 'reason' => ''], '/leaves/new');
        self::assertSame(303, $res['status'], strip_tags(substr($res['body'], 0, 3000)));
        preg_match('#/leaves/(\d+)#', (string) $res['location'], $m);
        $leaveId = $m[1];
        $over = $this->post('/leaves', ['leave_type_id' => $paid, 'unit' => 'full', 'start_date' => self::workday(40), 'end_date' => self::workday(40), 'reason' => ''], '/leaves/new');
        self::assertSame(200, $this->request('GET', '/leaves')['status']);
        $dup = $this->post('/leaves', ['leave_type_id' => $paid, 'unit' => 'full', 'start_date' => $start, 'end_date' => $start, 'reason' => ''], '/leaves/new');
        self::assertSame(409, $dup['status'], '期間が重なる申請は 409');
        self::assertSame(303, $over['status'], '残り 3 日なので 1 日は申請できる');

        // ---- 他部署の承認者は承認できない (403) ----
        $this->as('dev')->login('ito@example.com', DemoSeeder::PASSWORD);
        self::assertSame(403, $this->api("/api/approvals/leaves/{$leaveId}/approve")['status']);

        // ---- 承認者 (営業部): 休暇を承認、勤怠修正を承認、1 件を却下 ----
        $this->as('approver')->login(DemoSeeder::ACCOUNTS['承認者 (営業部長)'], DemoSeeder::PASSWORD);
        $pending = $this->request('GET', '/api/approvals', [], ['Accept' => 'application/json']);
        self::assertSame(200, $pending['status']);
        $mine = array_values(array_filter($pending['json']['data']['leaves'], static fn ($l) => $l['user_name'] === $xssName));
        self::assertCount(2, $mine);
        $corr = array_values(array_filter($pending['json']['data']['corrections'], static fn ($c) => $c['user_name'] === $xssName));
        self::assertCount(1, $corr);

        $ok = $this->api("/api/approvals/leaves/{$leaveId}/approve", ['comment' => '承認します']);
        self::assertSame(200, $ok['status'], $ok['body']);
        self::assertTrue($ok['json']['ok']);
        self::assertSame(409, $this->api("/api/approvals/leaves/{$leaveId}/approve")['status'], '二重の承認は 409');
        $other = $mine[0]['id'] === (int) $leaveId ? $mine[1]['id'] : $mine[0]['id'];
        self::assertSame(422, $this->api("/api/approvals/leaves/{$other}/reject", ['comment' => ''])['status'], '却下は理由必須');
        self::assertSame(200, $this->api("/api/approvals/leaves/{$other}/reject", ['comment' => '日程を再調整してください'])['status']);
        $c = $this->api("/api/approvals/corrections/{$corr[0]['id']}/approve");
        self::assertSame(200, $c['status'], $c['body']);

        // ---- 社員: 残日数と勤怠に反映されている ----
        $this->as('employee');
        $leaves = $this->request('GET', '/leaves');
        self::assertMatchesRegularExpression('/class="balance-value">3<\/span>/', $leaves['body'], '5 日 − 承認 2 日 = 3 日');
        $month = substr($past, 0, 7);
        $monthly = $this->request('GET', "/attendance/monthly?month={$month}");
        self::assertStringContainsString('19:30', $monthly['body']);
        $csv = $this->request('GET', "/attendance/monthly/export?month={$month}");
        self::assertSame(200, $csv['status']);
        self::assertStringStartsWith("\xEF\xBB\xBF", $csv['body']);
        self::assertStringContainsString($past, $csv['body']);

        // ---- 管理者: 一覧・CSV・監査ログ ----
        $this->as('admin');
        $report = $this->request('GET', "/reports/leaves/export?keyword={$suffix}&from={$start}&to={$end}");
        self::assertSame(200, $report['status']);
        self::assertMatchesRegularExpression('/^Content-Type: text\/csv/mi', $report['headers']);
        self::assertStringContainsString($start, $report['body']);
        $audit = $this->request('GET', '/admin/audit-logs?keyword=' . $suffix);
        self::assertStringContainsString('休暇の承認', $audit['body']);
        self::assertStringContainsString('勤怠修正の承認', $audit['body']);
        self::assertSame(200, $this->request('GET', '/admin/audit-logs/export')['status']);

        // ---- 管理者が無効化すると、社員のセッションはすぐ切れる ----
        $res = $this->post("/admin/users/{$userId}/deactivate", [], "/admin/users/{$userId}/edit");
        self::assertStringContainsString('無効にしました', $this->flash($res));
        $this->as('employee');
        $after = $this->request('GET', '/');
        self::assertSame(303, $after['status']);
        self::assertStringEndsWith('/login', (string) $after['location']);
        $relogin = $this->request('POST', '/login', ['email' => $email, 'password' => $password, '_token' => $this->token('/login')]);
        self::assertSame(422, $relogin['status'], '無効な社員はログインできない');
    }

    public function testPasswordChangeLogsOutOtherSessions(): void
    {
        $suffix = bin2hex(random_bytes(3));
        $email = "e2e-pw-{$suffix}@example.com";
        $this->as('admin')->login(DemoSeeder::ACCOUNTS['システム管理者'], DemoSeeder::PASSWORD);
        $res = $this->post('/admin/users', [
            'employee_code' => 'E2P-' . $suffix, 'name' => 'パスワード 変更' . $suffix, 'name_kana' => '', 'email' => $email, 'role' => 'employee',
            'department_id' => '', 'hire_date' => date('Y-m-d'), 'password' => 'FirstPass123',
        ], '/admin/users/new');
        self::assertSame(303, $res['status']);
        preg_match('#/admin/users/(\d+)/edit#', (string) $res['location'], $m);
        $userId = $m[1];

        $this->as('pc')->login($email, 'FirstPass123');
        $this->as('phone')->login($email, 'FirstPass123');
        $weak = $this->post('/account/password', ['current_password' => 'FirstPass123', 'new_password' => 'short', 'new_password_confirmation' => 'short'], '/account/password');
        self::assertSame(422, $weak['status'], '短いパスワードは不可');
        $res = $this->post('/account/password', ['current_password' => 'FirstPass123', 'new_password' => 'SecondPass456', 'new_password_confirmation' => 'SecondPass456'], '/account/password');
        self::assertSame(303, $res['status']);
        self::assertSame(200, $this->request('GET', '/')['status'], '変更した端末はログインしたまま');
        $this->as('pc');
        self::assertSame(303, $this->request('GET', '/')['status'], '他の端末はログアウトされる');
        $this->login($email, 'SecondPass456');

        // ログアウト後は戻れない
        $out = $this->post('/logout', []);
        self::assertSame(303, $out['status']);
        self::assertSame(303, $this->request('GET', '/attendance')['status']);

        // 5 回続けて間違えるとロック (正しいパスワードでも入れない)
        for ($i = 0; $i < 5; $i++) {
            $this->request('POST', '/login', ['email' => $email, 'password' => 'WrongPass999', '_token' => $this->token('/login')]);
        }
        $locked = $this->request('POST', '/login', ['email' => $email, 'password' => 'SecondPass456', '_token' => $this->token('/login')]);
        self::assertSame(422, $locked['status']);
        self::assertStringContainsString('ロック', $locked['body']);

        // 管理者がパスワードを再設定すると、ロックも解除され、仮パスワード (1 回だけ表示) でログインできる
        $this->as('admin');
        self::assertStringContainsString('ロックを解除', $this->request('GET', "/admin/users/{$userId}/edit")['body']);
        $res = $this->post("/admin/users/{$userId}/reset-password", [], "/admin/users/{$userId}/edit");
        self::assertSame(303, $res['status']);
        $page = $this->request('GET', "/admin/users/{$userId}/edit");
        self::assertMatchesRegularExpression('/class="temp-password">([A-Za-z0-9]{12})</', $page['body']);
        preg_match('/class="temp-password">([A-Za-z0-9]{12})</', $page['body'], $m);
        self::assertStringNotContainsString('temp-password', $this->request('GET', "/admin/users/{$userId}/edit")['body'], '仮パスワードは 1 回だけ表示');
        $this->as('phone')->login($email, $m[1]);
    }
}
