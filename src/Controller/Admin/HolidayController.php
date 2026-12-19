<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repository\HolidayRepository;

final class HolidayController extends Controller
{
    public function index(Request $req): Response
    {
        $year = preg_match('/^20\d{2}$/', $req->q('year')) ? (int) $req->q('year') : (int) substr($this->today(), 0, 4);
        return $this->page($year, [], []);
    }

    public function store(Request $req): Response
    {
        $data = [
            'holiday_date' => Validator::ascii($req->post['holiday_date'] ?? ''),
            'name' => Validator::text($req->post['name'] ?? ''),
            'kind' => Validator::text($req->post['kind'] ?? 'company'),
        ];
        $v = (new Validator($data))->date('holiday_date', '日付')->required('name', '名称')->maxLength('name', 50, '名称')
            ->in('kind', ['national', 'company'], '種類');
        $repo = new HolidayRepository($this->pdo);
        if (!$v->has('holiday_date') && $repo->exists($data['holiday_date'])) {
            $v->add('holiday_date', 'この日付は既に登録されています。');
        }
        $year = Validator::isValidDate($data['holiday_date']) ? (int) substr($data['holiday_date'], 0, 4) : (int) substr($this->today(), 0, 4);
        if ($v->fails()) {
            return $this->page($year, $v->errors(), $data, 422);
        }
        $id = $repo->create($data['holiday_date'], $data['name'], $data['kind']);
        $this->audit->log('holiday.create', 'holiday', $id, "{$data['holiday_date']} {$data['name']} を休日に登録");
        return $this->redirect("/admin/holidays?year={$year}", "{$data['holiday_date']} を休日に登録しました。");
    }

    public function delete(Request $req, array $p): Response
    {
        $repo = new HolidayRepository($this->pdo);
        $h = $this->found($repo->find($p['id']));
        $repo->delete((int) $h['id']);
        $this->audit->log('holiday.delete', 'holiday', (int) $h['id'], "{$h['holiday_date']} {$h['name']} を休日から削除");
        return $this->redirect('/admin/holidays?year=' . substr((string) $h['holiday_date'], 0, 4), "{$h['holiday_date']} を休日から削除しました。");
    }

    /** @param array<string,string> $errors @param array<string,string> $values */
    private function page(int $year, array $errors, array $values, int $status = 200): Response
    {
        $repo = new HolidayRepository($this->pdo);
        $years = $repo->years();
        $years[] = $year;
        $years[] = (int) substr($this->today(), 0, 4) + 1;
        $years = array_values(array_unique($years));
        sort($years);
        $weekly = $this->workplace->rules()->weeklyHolidays;
        return $this->view('admin/holidays', [
            'title' => '祝日・休日設定',
            'year' => $year,
            'years' => $years,
            'rows' => $repo->byYear($year),
            'errors' => $errors,
            'values' => $values + ['holiday_date' => '', 'name' => '', 'kind' => 'company'],
            'weekly' => implode('・', array_map(static fn (int $d) => WEEKDAYS[$d] . '曜', $weekly)),
        ], $status);
    }
}
