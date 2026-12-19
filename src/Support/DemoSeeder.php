<?php

declare(strict_types=1);

namespace App\Support;

use App\Core\Auth;
use App\Core\Clock;
use App\Repository\AnnouncementRepository;
use App\Repository\AttendanceRepository;
use App\Repository\DepartmentRepository;
use App\Repository\UserRepository;
use App\Service\AttendanceService;
use App\Service\AuditLogger;
use App\Service\CorrectionService;
use App\Service\GrantService;
use App\Service\LeaveService;
use App\Service\Workplace;
use PDO;

/**
 * デモ用の架空データ (会社・人物・メールアドレスはすべて架空。メールは example.com)。
 * 実行日を基準に、5 か月前の月初から前日までの勤怠 (ダッシュボードの直近 6 か月のグラフが埋まるように)と、休暇・勤怠修正の申請 (承認済み・却下・取消・申請中) を作る。
 * 休暇と勤怠修正は実際のサービスクラスを通して登録するので、残日数・監査ログも画面操作と同じ形で残る。
 * 乱数の種を固定しているため、同じ日に実行すれば同じデータになる。
 */
final class DemoSeeder
{
    public const PASSWORD = 'DemoPass2026';

    public const ACCOUNTS = [
        'システム管理者' => 'admin@example.com',
        '承認者 (営業部長)' => 'approver@example.com',
        '一般社員 (営業部)' => 'employee@example.com',
    ];

    /** bin/seed.php --fresh で作り直すテーブル (外部キーの逆順) */
    public const TABLES = [
        'audit_logs', 'announcements', 'leave_usages', 'leave_grants', 'leave_grant_rules', 'leave_requests', 'leave_types',
        'attendance_corrections', 'attendance_records', 'holidays', 'settings', 'users', 'departments',
    ];

    private const IP = '192.0.2.10'; // 説明用に予約されたアドレス (RFC 5737)

    /**
     * 社員: [キー, 社員番号, 氏名, かな, メール, 役割, 部署, 入社日, 残業の傾向 (分/日)]
     * @var list<array{0:string,1:string,2:string,3:string,4:string,5:string,6:string,7:string,8:int}>
     */
    private const PEOPLE = [
        ['admin', 'E0001', '山田 花子', 'やまだ はなこ', 'admin@example.com', 'admin', '総務部', '2015-04-01', 30],
        ['matsumoto', 'E0013', '松本 恵', 'まつもと めぐみ', 'matsumoto@example.com', 'employee', '総務部', '2026-08-01', 0],
        ['sato', 'E0002', '佐藤 健一', 'さとう けんいち', 'approver@example.com', 'approver', '営業部', '2012-04-01', 150],
        ['suzuki', 'E0003', '鈴木 一郎', 'すずき いちろう', 'employee@example.com', 'employee', '営業部', '2023-04-01', 50],
        ['takahashi', 'E0004', '高橋 美咲', 'たかはし みさき', 'takahashi@example.com', 'employee', '営業部', '2021-04-01', 30],
        ['tanaka', 'E0005', '田中 翔太', 'たなか しょうた', 'tanaka@example.com', 'employee', '営業部', '2024-10-01', 40],
        ['ito', 'E0006', '伊藤 誠', 'いとう まこと', 'ito@example.com', 'approver', '開発部', '2016-07-01', 90],
        ['watanabe', 'E0007', '渡辺 結衣', 'わたなべ ゆい', 'watanabe@example.com', 'employee', '開発部', '2022-04-01', 20],
        ['nakamura', 'E0008', '中村 大輔', 'なかむら だいすけ', 'nakamura@example.com', 'employee', '開発部', '2019-10-01', 70],
        ['kobayashi', 'E0009', '小林 さくら', 'こばやし さくら', 'kobayashi@example.com', 'employee', '開発部', '2025-04-01', 10],
        ['kato', 'E0010', '加藤 由美', 'かとう ゆみ', 'kato@example.com', 'approver', 'カスタマーサポート部', '2018-04-01', 60],
        ['yoshida', 'E0011', '吉田 拓也', 'よしだ たくや', 'yoshida@example.com', 'employee', 'カスタマーサポート部', '2020-07-01', 45],
        ['yamamoto', 'E0012', '山本 彩', 'やまもと あや', 'yamamoto@example.com', 'employee', 'カスタマーサポート部', '2023-10-01', 15],
        ['inoue', 'E0014', '井上 健', 'いのうえ けん', 'inoue@example.com', 'employee', '開発部', '2019-04-01', 0],
    ];

    private Workplace $workplace;
    private AuditLogger $audit;
    private LeaveService $leaves;
    private CorrectionService $corrections;
    private AttendanceService $attendance;
    private AttendanceRepository $records;
    /** @var array<string,array<string,mixed>> キー => users の行 */
    private array $users = [];
    /** @var array<string,int> 名前 => leave_types.id */
    private array $types = [];
    /** @var array<int,array<string,string>> user_id => [日付 => full|am|pm] 承認済みの休暇 */
    private array $leaveDays = [];
    private string $start;
    private string $now;

    public function __construct(private PDO $pdo, private string $today)
    {
        $this->workplace = new Workplace($pdo);
        $this->audit = new AuditLogger($pdo);
        $this->leaves = new LeaveService($pdo, $this->workplace, $this->audit);
        $this->corrections = new CorrectionService($pdo, $this->workplace, $this->audit);
        $this->attendance = new AttendanceService($pdo, $this->workplace, $this->audit);
        $this->records = new AttendanceRepository($pdo);
        $this->start = (new \DateTimeImmutable($today))->modify('first day of -5 month')->format('Y-m-d');
        $this->now = Clock::now()->format('Y-m-d H:i:s');
    }

    public function isEmpty(): bool
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
    }

    /** @return array<string,int> 作成した件数 */
    public function run(): array
    {
        mt_srand(20261219);
        AuditLogger::setIp(self::IP);
        $clock = Clock::frozenAt();
        try {
            $this->createUsers();
            foreach ($this->pdo->query('SELECT id, name FROM leave_types') as $t) {
                $this->types[(string) $t['name']] = (int) $t['id'];
            }
            $this->createGrants();
            $this->createPastLeaves();
            $this->createAttendance();
            $this->createCorrections();
            $this->createUpcomingLeaves();
            $this->createAnnouncements();
            $this->createLogins();
        } finally {
            Clock::freeze($clock);
            Auth::setUser(null);
            AuditLogger::setIp('');
        }
        $count = fn (string $table): int => (int) $this->pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
        return [
            'departments' => $count('departments'), 'users' => $count('users'), 'attendance_records' => $count('attendance_records'),
            'leave_requests' => $count('leave_requests'), 'attendance_corrections' => $count('attendance_corrections'),
            'leave_grants' => $count('leave_grants'), 'announcements' => $count('announcements'), 'audit_logs' => $count('audit_logs'),
        ];
    }

    private function createUsers(): void
    {
        $departments = new DepartmentRepository($this->pdo);
        $deptIds = [];
        foreach (['総務部', '営業部', '開発部', 'カスタマーサポート部'] as $i => $name) {
            $deptIds[$name] = $departments->create($name, ($i + 1) * 10);
        }
        $repo = new UserRepository($this->pdo);
        foreach (self::PEOPLE as [$key, $code, $name, $kana, $email, $role, $dept, $hire]) {
            $id = $repo->create([
                'employee_code' => $code, 'name' => $name, 'name_kana' => $kana, 'email' => $email,
                'role' => $role, 'department_id' => $deptIds[$dept], 'hire_date' => $hire,
            ], self::PASSWORD);
            $this->users[$key] = (array) $repo->find($id);
        }
        // 退職者 (無効化済み。ログインできず、一覧では「無効」と表示される)
        $repo->setActive((int) $this->users['inoue']['id'], false);
        $this->at($this->start . ' 10:00:00', 'admin', function (): void {
            $this->audit->log('user.deactivate', 'user', (int) $this->users['inoue']['id'], '井上 健 さんを無効化 (退職)');
        });
    }

    private function createGrants(): void
    {
        $grants = new GrantService($this->pdo, $this->workplace, $this->audit);
        // 勤続月数に応じた自動付与 (失効済みのものは作られない)
        $this->at($this->stamp($this->today, '08:30'), 'admin', fn () => $grants->runAuto($this->users['admin'], $this->today));
        // 入社半年前の社員への個別付与 (就業規則で入社時に付与する例)
        $hire = (string) $this->users['matsumoto']['hire_date'];
        $this->at($hire . ' 10:00:00', 'admin', fn () => $grants->manual($this->users['admin'], [
            'user_id' => (string) $this->users['matsumoto']['id'], 'days' => '3', 'grant_date' => $hire, 'note' => '入社時付与 (就業規則第 20 条)',
        ]));
    }

    /** 過去の休暇 (承認済み・却下・取消) */
    private function createPastLeaves(): void
    {
        $plan = [
            // [社員, 種類, 単位, 開始の営業日 (月初からの番号), 日数, 理由, 結果, 承認者, コメント]
            ['suzuki', '年次有給休暇', 'full', 12, 1, '', 'approved', 'sato', ''],
            ['suzuki', '年次有給休暇', 'am', 31, 1, '通院のため', 'approved', 'sato', ''],
            ['takahashi', '年次有給休暇', 'full', 7, 2, '家族旅行', 'approved', 'sato', '楽しんできてください。'],
            ['takahashi', '慶弔休暇', 'full', 40, 1, '親族の法事', 'approved', 'sato', ''],
            ['tanaka', '欠勤', 'full', 22, 1, '体調不良 (発熱)', 'approved', 'sato', 'お大事にしてください。'],
            ['sato', '年次有給休暇', 'full', 26, 1, '', 'approved', 'admin', ''],
            ['watanabe', '年次有給休暇', 'full', 15, 3, '帰省', 'approved', 'ito', ''],
            ['nakamura', '年次有給休暇', 'pm', 18, 1, '役所の手続き', 'approved', 'ito', ''],
            ['kobayashi', '年次有給休暇', 'full', 28, 1, '', 'rejected', 'ito', 'リリース日のため、別の日で再申請してください。'],
            ['kobayashi', '年次有給休暇', 'full', 33, 1, '', 'approved', 'ito', ''],
            ['yamamoto', '慶弔休暇', 'full', 10, 1, '友人の結婚式', 'approved', 'kato', ''],
            ['yoshida', '年次有給休暇', 'full', 36, 1, '', 'cancelled', null, ''],
            ['ito', '年次有給休暇', 'full', 44, 2, 'リフレッシュ休暇', 'approved', 'admin', ''],
        ];
        $workdays = $this->workdays($this->start, $this->addDays($this->today, -1));
        foreach ($plan as [$who, $type, $unit, $offset, $length, $reason, $result, $approver, $comment]) {
            if (!isset($workdays[$offset + $length - 1])) {
                continue; // 月の途中に実行した場合など、範囲外の予定は作らない
            }
            $first = $workdays[$offset];
            $last = $workdays[$offset + $length - 1];
            $id = $this->applyLeave($who, $type, $unit, $first, $last, $reason, $this->addDays($first, -6) . ' 17:40:00');
            $decidedAt = $this->addDays($first, -5) . ' 09:15:00';
            if ($result === 'cancelled') {
                $this->at($this->addDays($first, -3) . ' 12:10:00', $who, fn () => $this->leaves->cancel($this->users[$who], $id));
                $this->pdo->prepare('UPDATE leave_requests SET cancelled_at = :t WHERE id = :id')->execute(['t' => $this->addDays($first, -3) . ' 12:10:00', 'id' => $id]);
                continue;
            }
            $this->decideLeave($id, (string) $approver, $result, $comment, $decidedAt);
            if ($result === 'approved') {
                foreach ($this->workdays($first, $last) as $d) {
                    $this->leaveDays[(int) $this->users[$who]['id']][$d] = $unit;
                }
            }
        }
    }

    /** これからの休暇 (承認待ち・承認済み)。承認者の画面とカレンダーに表示される */
    private function createUpcomingLeaves(): void
    {
        $future = $this->workdays($this->addDays($this->today, 1), $this->addDays($this->today, 60));
        $plan = [
            ['takahashi', '年次有給休暇', 'full', 3, 1, '', 'approved', 'sato'],
            ['ito', '年次有給休暇', 'full', 14, 2, '家族の行事', 'approved', 'admin'],
            ['suzuki', '年次有給休暇', 'full', 9, 2, '私用のため', 'pending', null],
            ['tanaka', '年次有給休暇', 'pm', 5, 1, '引っ越しの立ち会い', 'pending', null],
            ['watanabe', '慶弔休暇', 'full', 12, 1, '親族の結婚式', 'pending', null],
            ['yamamoto', '年次有給休暇', 'full', 7, 1, '', 'pending', null],
            ['kobayashi', '年次有給休暇', 'full', 18, 1, '', 'pending', null],
        ];
        $applied = $this->stamp($this->addDays($this->today, -1), '18:20');
        foreach ($plan as $i => [$who, $type, $unit, $offset, $length, $reason, $result, $approver]) {
            $first = $future[$offset];
            $last = $future[$offset + $length - 1];
            $at = (new \DateTimeImmutable($applied))->modify('-' . (count($plan) - $i) * 47 . ' minutes')->format('Y-m-d H:i:s');
            $id = $this->applyLeave($who, $type, $unit, $first, $last, $reason, $at);
            if ($result === 'approved') {
                $this->decideLeave($id, (string) $approver, 'approved', '', $this->stamp($this->today, '09:05'));
            }
        }
    }

    private function applyLeave(string $who, string $type, string $unit, string $first, string $last, string $reason, string $at): int
    {
        $id = $this->at($at, $who, fn () => $this->leaves->apply($this->users[$who], [
            'leave_type_id' => (string) $this->types[$type], 'unit' => $unit, 'start_date' => $first, 'end_date' => $last, 'reason' => $reason,
        ]));
        $this->pdo->prepare('UPDATE leave_requests SET created_at = :t WHERE id = :id')->execute(['t' => $at, 'id' => $id]);
        return $id;
    }

    private function decideLeave(int $id, string $approver, string $result, string $comment, string $at): void
    {
        $this->at($at, $approver, function () use ($id, $approver, $result, $comment): void {
            $result === 'approved'
                ? $this->leaves->approve($this->users[$approver], $id, $comment)
                : $this->leaves->reject($this->users[$approver], $id, $comment);
        });
        $this->pdo->prepare('UPDATE leave_requests SET decided_at = :t WHERE id = :id')->execute(['t' => $at, 'id' => $id]);
    }

    /** 5 か月前の月初から前日までの勤怠と、今日の打刻 */
    private function createAttendance(): void
    {
        $calendar = $this->workplace->calendar();
        $yesterday = $this->addDays($this->today, -1);
        $lastWorkday = null;
        foreach ($this->workdays($this->addDays($this->today, -10), $yesterday) as $d) {
            $lastWorkday = $d;
        }
        $holidayWorkers = ['nakamura' => true];
        foreach (self::PEOPLE as [$key, , , , , , , $hire, $overtime]) {
            if ($key === 'inoue') {
                continue;
            }
            $userId = (int) $this->users[$key]['id'];
            for ($d = max($this->start, $hire); $d <= $yesterday; $d = $this->addDays($d, 1)) {
                $isHoliday = $calendar->isHoliday($d);
                if ($isHoliday) {
                    // 月に 1 回、土曜に休日出勤する社員
                    if (isset($holidayWorkers[$key]) && (int) date('w', (int) strtotime($d)) === 6 && (int) substr($d, 8, 2) <= 7) {
                        $this->work($userId, $d, '10:02', '15:10', 60);
                    }
                    continue;
                }
                $leave = $this->leaveDays[$userId][$d] ?? null;
                if ($leave === 'full') {
                    continue;
                }
                if ($key === 'suzuki' && $d === $lastWorkday) {
                    // 退勤の打刻忘れ (ダッシュボードに警告が出て、勤怠修正の申請につながる)
                    $this->records->insertClockIn($userId, $d, $d . ' 08:52:00');
                    continue;
                }
                if ($leave === 'am') {
                    $this->work($userId, $d, $this->jitter('12:50', 0, 8), $this->jitter('18:00', 0, 25), 0);
                    continue;
                }
                if ($leave === 'pm') {
                    $this->work($userId, $d, $this->jitter('08:45', 0, 12), $this->jitter('12:58', 0, 6), 0);
                    continue;
                }
                if ($key === 'yoshida' && mt_rand(1, 100) <= 6) {
                    // 夜間の障害対応 (日をまたぐ勤務)
                    $this->work($userId, $d, '15:00', '00:35', 60, true);
                    continue;
                }
                $in = mt_rand(1, 100) <= 3 ? $this->jitter('09:25', 0, 20) : $this->jitter('08:38', 0, 22);
                $extra = max(0, $overtime + mt_rand(-35, 45));
                $out = (new \DateTimeImmutable("{$d} 18:00"))->modify("+{$extra} minutes")->format('H:i');
                $this->work($userId, $d, $in, $out, mt_rand(1, 100) <= 8 ? 45 : 60);
            }
        }
        $this->createToday();
    }

    /** 今日の打刻 (実行時刻までに済んでいるはずのものだけ)。デモ用の 3 アカウントは未打刻のままにする */
    private function createToday(): void
    {
        $hour = (int) substr($this->now, 11, 2);
        $d = $this->today;
        $isHoliday = $this->workplace->calendar()->isHoliday($d);
        $people = $isHoliday ? ['nakamura', 'yoshida'] : ['takahashi', 'tanaka', 'ito', 'watanabe', 'nakamura', 'kobayashi', 'kato', 'yamamoto', 'matsumoto'];
        $startHour = $isHoliday ? 10 : 9;
        if ($hour < $startHour + 1 || $hour < (int) $this->workplace->dayChangeHour()) {
            return;
        }
        foreach ($people as $i => $key) {
            $userId = (int) $this->users[$key]['id'];
            if (isset($this->leaveDays[$userId][$d])) {
                continue;
            }
            $in = $d . ' ' . $this->jitter(sprintf('%02d:40', $startHour - 1), 0, 25) . ':00';
            $id = $this->records->insertClockIn($userId, $d, $in);
            if ($hour >= 19 && $i % 2 === 0) {
                $out = $d . ' ' . $this->jitter('18:05', 0, 40) . ':00';
                $this->records->update($id, $this->attendance->compute($d, $in, $out, 60) + ['clock_out' => $out, 'break_minutes' => 60]);
            } elseif ($hour >= 13) {
                $this->records->update($id, ['break_minutes' => 60]);
            } elseif ($hour === 12 && $i % 3 === 0) {
                $this->records->update($id, ['break_started_at' => $d . ' 12:00:00']);
            }
        }
    }

    private function work(int $userId, string $date, string $in, string $out, int $break, bool $nextDay = false): void
    {
        $clockIn = "{$date} {$in}:00";
        $outDate = $nextDay || $out < $in ? $this->addDays($date, 1) : $date;
        $clockOut = "{$outDate} {$out}:00";
        $this->records->insertFull($userId, $date, $this->attendance->compute($date, $clockIn, $clockOut, $break) + [
            'clock_in' => $clockIn, 'clock_out' => $clockOut, 'break_minutes' => $break, 'source' => 'punch',
        ]);
    }

    /** 勤怠修正の申請 (承認済み・却下・申請中) */
    private function createCorrections(): void
    {
        $days = $this->workdays($this->start, $this->addDays($this->today, -1));
        $n = count($days);
        $plan = [
            // [社員, 営業日の番号, 出勤, 退勤, 休憩, 理由, 結果, 承認者, コメント]
            ['suzuki', 20, '08:50', '20:40', 60, '客先対応で残業したが、退勤の打刻が早く押されていたため', 'approved', 'sato', '確認しました。'],
            ['takahashi', 35, '09:00', '18:00', 60, '出勤時に打刻を忘れたため', 'rejected', 'sato', '入館記録と合わないため、出勤時刻を確認して再申請してください。'],
            ['nakamura', 38, '08:45', '21:30', 60, 'リリース作業の延長', 'approved', 'ito', ''],
            ['tanaka', $n - 3, '08:55', '18:10', 30, '休憩を 30 分で切り上げたため', 'pending', null, ''],
            ['watanabe', $n - 2, '09:00', '19:45', 60, '障害対応で退勤が遅くなったが、打刻が漏れていた', 'pending', null, ''],
        ];
        foreach ($plan as [$who, $index, $in, $out, $break, $reason, $result, $approver, $comment]) {
            $date = $days[$index] ?? null;
            $userId = (int) $this->users[$who]['id'];
            if ($date === null || isset($this->leaveDays[$userId][$date]) || $this->records->findByUserDate($userId, $date) === null) {
                continue;
            }
            $appliedAt = $this->addDays($date, 1) . ' 09:30:00';
            if ($appliedAt > $this->now) {
                $appliedAt = $this->now;
            }
            $id = $this->at($appliedAt, $who, fn () => $this->corrections->apply($this->users[$who], [
                'work_date' => $date, 'clock_in' => $in, 'clock_out' => $out, 'break_minutes' => (string) $break, 'reason' => $reason,
            ]));
            $this->pdo->prepare('UPDATE attendance_corrections SET created_at = :t WHERE id = :id')->execute(['t' => $appliedAt, 'id' => $id]);
            if ($result === 'pending') {
                continue;
            }
            $decidedAt = $this->addDays($date, 2) . ' 10:20:00';
            $this->at($decidedAt, (string) $approver, function () use ($id, $approver, $result, $comment): void {
                $result === 'approved'
                    ? $this->corrections->approve($this->users[$approver], $id, $comment)
                    : $this->corrections->reject($this->users[$approver], $id, $comment);
            });
            $this->pdo->prepare('UPDATE attendance_corrections SET decided_at = :t WHERE id = :id')->execute(['t' => $decidedAt, 'id' => $id]);
        }
    }

    private function createAnnouncements(): void
    {
        $repo = new AnnouncementRepository($this->pdo);
        $adminId = (int) $this->users['admin']['id'];
        $year = (int) substr($this->today, 0, 4);
        $items = [
            ['年末年始休業のお知らせ', "{$year}年12月29日 (火) から " . ($year + 1) . "年1月3日 (日) まで、会社休日です。\n休業中の緊急連絡は総務部の当番まで。", $this->addDays($this->today, -12), null, 1],
            ['有給休暇の計画的な取得について', "年 5 日の取得が必要な方は、残日数とあわせて休暇申請画面で確認してください。\n部署内で日程が重ならないよう、休暇カレンダーも活用してください。", $this->addDays($this->today, -30), null, 0],
            ['勤怠の締め日について', "毎月の勤怠は翌月 3 営業日までに確認してください。\n打刻漏れは「勤怠修正の申請」から申請し、承認者の承認を受けてください。", $this->addDays($this->today, -45), null, 0],
            ['システムメンテナンス (終了済み)', '予定していたメンテナンスは完了しました。', $this->addDays($this->today, -80), $this->addDays($this->today, -60), 0],
        ];
        foreach ($items as [$title, $body, $from, $until, $important]) {
            $id = $repo->create(['title' => $title, 'body' => $body, 'publish_from' => $from, 'publish_until' => $until, 'is_important' => $important], $adminId);
            $this->at($from . ' 09:00:00', 'admin', fn () => $this->audit->log('announcement.create', 'announcement', $id, $title));
        }
    }

    /** 監査ログの例 (ログイン・ログイン失敗) */
    private function createLogins(): void
    {
        foreach ($this->workdays($this->addDays($this->today, -7), $this->addDays($this->today, -1)) as $d) {
            foreach (['admin' => '08:41', 'sato' => '08:47', 'suzuki' => '08:50'] as $who => $time) {
                $this->at("{$d} {$time}:00", $who, fn () => $this->audit->log('auth.login', 'user', (int) $this->users[$who]['id'], 'ログイン'));
            }
        }
        $d = $this->addDays($this->today, -2);
        $this->at("{$d} 08:44:00", null, fn () => $this->audit->log('auth.login_failed', 'user', null, 'ログイン失敗 (unknown@example.com)', null, ''));
    }

    // ---------- 補助 ----------

    /**
     * 時刻を固定し、操作者としてログインした状態で処理を行う。監査ログの日時も合わせる。
     * @template T
     * @param callable():T $fn
     * @return T
     */
    private function at(string $datetime, ?string $who, callable $fn): mixed
    {
        $before = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
        $clock = Clock::frozenAt();
        Clock::freeze($datetime);
        Auth::setUser($who !== null ? $this->users[$who] : null);
        try {
            $result = $fn();
        } finally {
            Clock::freeze($clock);
            Auth::setUser(null);
        }
        $this->pdo->prepare('UPDATE audit_logs SET created_at = :t WHERE id > :id')->execute(['t' => $datetime, 'id' => $before]);
        return $result;
    }

    /** @return list<string> 期間内の営業日 */
    private function workdays(string $from, string $to): array
    {
        $out = [];
        $calendar = $this->workplace->calendar();
        for ($d = $from; $d <= $to; $d = $this->addDays($d, 1)) {
            if (!$calendar->isHoliday($d)) {
                $out[] = $d;
            }
        }
        return $out;
    }

    private function addDays(string $date, int $days): string
    {
        return (new \DateTimeImmutable($date))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /** 実行時刻より後にならない日時 */
    private function stamp(string $date, string $time): string
    {
        $t = "{$date} {$time}:00";
        return $t > $this->now ? $this->now : $t;
    }

    private function jitter(string $time, int $min, int $max): string
    {
        return (new \DateTimeImmutable("2000-01-01 {$time}"))->modify('+' . mt_rand($min, $max) . ' minutes')->format('H:i');
    }
}
