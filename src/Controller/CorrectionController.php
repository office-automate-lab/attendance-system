<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repository\AttendanceRepository;
use App\Repository\CorrectionRepository;
use App\Service\CorrectionService;
use App\Service\ServiceException;

final class CorrectionController extends Controller
{
    public function index(Request $req): Response
    {
        $repo = new CorrectionRepository($this->pdo);
        $status = in_array($req->q('status'), ['pending', 'approved', 'rejected', 'cancelled'], true) ? $req->q('status') : '';
        $f = ['user_id' => $this->userId(), 'status' => $status];
        $pager = Paginator::fromRequest($req, $repo->count($f));
        return $this->view('corrections/index', [
            'title' => '勤怠修正申請',
            'rows' => $repo->search($f, $pager->perPage, $pager->offset()),
            'pager' => $pager,
            'status' => $status,
        ]);
    }

    public function create(Request $req): Response
    {
        $date = Validator::isValidDate($req->q('date')) ? $req->q('date') : $this->today();
        return $this->form($this->defaults($date), []);
    }

    public function store(Request $req): Response
    {
        try {
            (new CorrectionService($this->pdo, $this->workplace, $this->audit))->apply($this->user(), $req->post);
        } catch (ServiceException $e) {
            if ($e->fields === []) {
                \App\Core\Session::flash('error', $e->getMessage());
            }
            return $this->form($req->post + ['work_date' => ''], $e->fields, $e->status);
        }
        return $this->redirect('/corrections', '勤怠修正を申請しました。承認されると勤怠に反映されます。');
    }

    public function cancel(Request $req, array $p): Response
    {
        try {
            (new CorrectionService($this->pdo, $this->workplace, $this->audit))->cancel($this->user(), $p['id']);
        } catch (ServiceException $e) {
            return $this->redirect('/corrections', $e->getMessage(), 'error');
        }
        return $this->redirect('/corrections', '修正申請を取り消しました。');
    }

    /** 入力欄の初期値: その日の打刻があればそれを、なければ所定の始業・終業 @return array<string,mixed> */
    private function defaults(string $date): array
    {
        $r = (new AttendanceRepository($this->pdo))->findByUserDate($this->userId(), $date);
        $out = [
            'work_date' => $date,
            'clock_in' => $this->workplace->setting('work_start', '09:00'),
            'clock_out' => $this->workplace->setting('work_end', '18:00'),
            'clock_out_next_day' => '',
            'break_minutes' => $this->workplace->setting('default_break_minutes', '60'),
            'reason' => '',
        ];
        if ($r !== null && $r['clock_in'] !== null) {
            $out['clock_in'] = substr((string) $r['clock_in'], 11, 5);
            $out['break_minutes'] = (string) $r['break_minutes'];
            if ($r['clock_out'] !== null) {
                $out['clock_out'] = substr((string) $r['clock_out'], 11, 5);
                $out['clock_out_next_day'] = substr((string) $r['clock_out'], 0, 10) > $date ? '1' : '';
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $values @param array<string,string> $errors */
    private function form(array $values, array $errors, int $status = 200): Response
    {
        $date = Validator::isValidDate((string) ($values['work_date'] ?? '')) ? (string) $values['work_date'] : $this->today();
        return $this->view('corrections/form', [
            'title' => '勤怠修正の申請',
            'values' => $values,
            'errors' => $errors,
            'current' => (new AttendanceRepository($this->pdo))->findByUserDate($this->userId(), $date),
            'today' => $this->today(),
        ], $status);
    }
}
