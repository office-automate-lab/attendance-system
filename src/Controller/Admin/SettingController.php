<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repository\LeaveTypeRepository;
use App\Repository\SettingRepository;

/** システム設定 (就業ルール・会社名など) と休暇種別 */
final class SettingController extends Controller
{
    public function index(Request $req): Response
    {
        return $this->page($this->current(), []);
    }

    public function save(Request $req): Response
    {
        $data = [
            'company_name' => Validator::text($req->post['company_name'] ?? ''),
            'work_start' => Validator::ascii($req->post['work_start'] ?? ''),
            'work_end' => Validator::ascii($req->post['work_end'] ?? ''),
            'scheduled_work_hours' => Validator::ascii($req->post['scheduled_work_hours'] ?? ''),
            'scheduled_work_mins' => Validator::ascii($req->post['scheduled_work_mins'] ?? '0'),
            'day_change_hour' => Validator::ascii($req->post['day_change_hour'] ?? ''),
            'auto_break_enabled' => !empty($req->post['auto_break_enabled']) ? '1' : '0',
            'auto_break_threshold_minutes' => Validator::ascii($req->post['auto_break_threshold_minutes'] ?? ''),
            'default_break_minutes' => Validator::ascii($req->post['default_break_minutes'] ?? ''),
            'overtime_alert_hours' => Validator::ascii($req->post['overtime_alert_hours'] ?? ''),
            'session_timeout_minutes' => Validator::ascii($req->post['session_timeout_minutes'] ?? ''),
        ];
        $weekly = array_values(array_unique(array_filter(
            array_map('strval', $req->inputArray('weekly_holidays')),
            static fn (string $d) => preg_match('/^[0-6]$/', $d) === 1
        )));
        sort($weekly);
        $v = (new Validator($data))
            ->required('company_name', '会社名')->maxLength('company_name', 100, '会社名')
            ->time('work_start', '始業時刻')->time('work_end', '終業時刻')
            ->integer('scheduled_work_hours', 1, 16, '所定労働時間 (時間)')
            ->integer('scheduled_work_mins', 0, 59, '所定労働時間 (分)')
            ->integer('day_change_hour', 0, 12, '日付の切り替え時刻')
            ->integer('auto_break_threshold_minutes', 0, 1440, '自動控除の基準 (分)')
            ->integer('default_break_minutes', 0, 240, '自動で差し引く休憩 (分)')
            ->integer('overtime_alert_hours', 1, 300, '残業の警告ライン (時間)')
            ->integer('session_timeout_minutes', 5, 1440, '自動ログアウトまでの時間 (分)');
        if (count($weekly) === 7) {
            $v->add('weekly_holidays', 'すべての曜日を定休日にはできません。');
        }
        if ($v->fails()) {
            return $this->page($data + ['weekly_holidays' => $weekly], $v->errors(), 422);
        }
        $values = [
            'company_name' => $data['company_name'],
            'work_start' => $data['work_start'],
            'work_end' => $data['work_end'],
            'scheduled_work_minutes' => (string) ((int) $data['scheduled_work_hours'] * 60 + (int) $data['scheduled_work_mins']),
            'day_change_hour' => (string) (int) $data['day_change_hour'],
            'auto_break_enabled' => $data['auto_break_enabled'],
            'auto_break_threshold_minutes' => (string) (int) $data['auto_break_threshold_minutes'],
            'default_break_minutes' => (string) (int) $data['default_break_minutes'],
            'weekly_holidays' => implode(',', $weekly),
            'overtime_alert_minutes' => (string) ((int) $data['overtime_alert_hours'] * 60),
            'session_timeout_minutes' => (string) (int) $data['session_timeout_minutes'],
        ];
        $before = $this->workplace->settings();
        $changed = array_keys(array_filter($values, static fn ($v, $k) => ($before[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));
        (new SettingRepository($this->pdo))->save($values);
        $this->audit->log('settings.update', 'settings', null, $changed === [] ? 'システム設定を保存 (変更なし)' : 'システム設定を変更: ' . implode(', ', $changed));
        return $this->redirect('/admin/settings', 'システム設定を保存しました。今後の打刻・計算から使われます (保存済みの勤怠は再計算しません)。');
    }

    public function storeLeaveType(Request $req): Response
    {
        [$data, $error] = $this->leaveTypeInput($req, 0);
        if ($error !== null) {
            return $this->redirect('/admin/settings#leave-types', $error, 'error');
        }
        $id = (new LeaveTypeRepository($this->pdo))->create($data['name'], $data['is_paid'], $data['allow_half_day'], $data['sort_order']);
        $this->audit->log('leave_type.create', 'leave_type', $id, "休暇種別「{$data['name']}」を登録");
        return $this->redirect('/admin/settings#leave-types', "休暇種別「{$data['name']}」を登録しました。");
    }

    public function updateLeaveType(Request $req, array $p): Response
    {
        $repo = new LeaveTypeRepository($this->pdo);
        $type = $this->found($repo->find($p['id']));
        [$data, $error] = $this->leaveTypeInput($req, (int) $type['id']);
        if ($error !== null) {
            return $this->redirect('/admin/settings#leave-types', $error, 'error');
        }
        // 年次有給休暇・欠勤はシステムが使う種別なので、無効化と有給/無給の変更はできない
        $system = $type['code'] !== null;
        $repo->update(
            (int) $type['id'],
            $data['name'],
            $system ? (bool) $type['is_paid'] : $data['is_paid'],
            $data['allow_half_day'],
            $data['sort_order'],
            $system ? true : $data['is_active']
        );
        $this->audit->log('leave_type.update', 'leave_type', (int) $type['id'], "休暇種別「{$type['name']}」を編集");
        return $this->redirect('/admin/settings#leave-types', "休暇種別「{$data['name']}」を保存しました。");
    }

    /** @return array{0:array<string,mixed>,1:?string} */
    private function leaveTypeInput(Request $req, int $exceptId): array
    {
        $name = Validator::text($req->post['name'] ?? '');
        $sort = Validator::ascii($req->post['sort_order'] ?? '0');
        $error = null;
        if ($name === '' || mb_strlen($name) > 30) {
            $error = '休暇種別の名称を 30 文字以内で入力してください。';
        } elseif (!preg_match('/^\d{1,4}$/', $sort)) {
            $error = '並び順は 0〜9999 の整数で入力してください。';
        } elseif ((new LeaveTypeRepository($this->pdo))->nameExists($name, $exceptId)) {
            $error = "休暇種別「{$name}」は既に登録されています。";
        }
        return [[
            'name' => $name, 'sort_order' => (int) $sort,
            'is_paid' => !empty($req->post['is_paid']), 'allow_half_day' => !empty($req->post['allow_half_day']),
            'is_active' => !empty($req->post['is_active']),
        ], $error];
    }

    /** @return array<string,mixed> */
    private function current(): array
    {
        $s = $this->workplace->settings();
        $r = $this->workplace->rules();
        return [
            'company_name' => $s['company_name'] ?? '',
            'work_start' => $s['work_start'] ?? '09:00',
            'work_end' => $s['work_end'] ?? '18:00',
            'scheduled_work_hours' => (string) intdiv($r->scheduledMinutes, 60),
            'scheduled_work_mins' => (string) ($r->scheduledMinutes % 60),
            'day_change_hour' => (string) $this->workplace->dayChangeHour(),
            'auto_break_enabled' => $r->autoBreakEnabled ? '1' : '0',
            'auto_break_threshold_minutes' => (string) $r->autoBreakThresholdMinutes,
            'default_break_minutes' => (string) $r->defaultBreakMinutes,
            'overtime_alert_hours' => (string) intdiv($r->overtimeAlertMinutes, 60),
            'session_timeout_minutes' => (string) $r->sessionTimeoutMinutes,
            'weekly_holidays' => array_map('strval', $r->weeklyHolidays),
        ];
    }

    /** @param array<string,mixed> $values @param array<string,string> $errors */
    private function page(array $values, array $errors, int $status = 200): Response
    {
        return $this->view('admin/settings', [
            'title' => 'システム設定',
            'values' => $values,
            'errors' => $errors,
            'types' => (new LeaveTypeRepository($this->pdo))->list(),
        ], $status);
    }
}
