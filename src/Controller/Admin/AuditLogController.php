<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Controller;
use App\Core\Csv;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repository\AuditLogRepository;
use App\Service\AuditLogger;

final class AuditLogController extends Controller
{
    public const GROUPS = [
        'auth.' => '認証', 'attendance.' => '打刻', 'correction.' => '勤怠修正', 'leave.' => '休暇', 'grant' => '有給付与',
        'user.' => '社員', 'department.' => '部署', 'holiday.' => '休日', 'leave_type.' => '休暇種別', 'settings.' => 'システム設定',
        'announcement.' => 'お知らせ', 'export.' => 'CSV 出力',
    ];

    public function index(Request $req): Response
    {
        $f = $this->filters($req);
        $repo = new AuditLogRepository($this->pdo);
        $pager = Paginator::fromRequest($req, $repo->count($f), 50);
        return $this->view('admin/audit-logs', [
            'title' => '監査ログ',
            'rows' => $repo->search($f, $pager->perPage, $pager->offset()),
            'pager' => $pager,
            'filters' => $f,
            'groups' => self::GROUPS,
        ]);
    }

    public function export(Request $req): Response
    {
        $f = $this->filters($req);
        $rows = array_map(static fn (array $r) => [
            $r['id'], $r['created_at'], $r['user_name'], AuditLogger::label((string) $r['action']), $r['action'],
            $r['target_type'], $r['target_id'] ?? '', $r['summary'], $r['ip_address'],
        ], (new AuditLogRepository($this->pdo))->search($f, 10000));
        $this->audit->log('export.csv', 'audit_log', null, '監査ログ (' . count($rows) . ' 件)');
        return Response::download(
            Csv::build(['ID', '日時', '操作者', '操作', '操作コード', '対象', '対象ID', '内容', 'IPアドレス'], $rows),
            'text/csv; charset=UTF-8',
            '監査ログ_' . ($f['from'] ?: 'all') . '_' . ($f['to'] ?: 'all') . '.csv'
        );
    }

    /** @return array{keyword:string, action:string, from:string, to:string} */
    private function filters(Request $req): array
    {
        return [
            'keyword' => mb_substr($req->q('keyword'), 0, 50),
            'action' => array_key_exists($req->q('action'), self::GROUPS) ? $req->q('action') : '',
            'from' => Validator::isValidDate($req->q('from')) ? $req->q('from') : '',
            'to' => Validator::isValidDate($req->q('to')) ? $req->q('to') : '',
        ];
    }
}
