<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Response;
use App\Repository\CorrectionRepository;
use App\Repository\LeaveRequestRepository;
use App\Service\ApprovalPolicy;
use App\Service\LeaveService;

/** 承認待ち一覧 (承認・却下は API で行う) */
final class ApprovalController extends Controller
{
    public function index(Request $req): Response
    {
        $user = $this->user();
        $tab = in_array($req->q('tab'), ['leaves', 'corrections', 'history'], true) ? $req->q('tab') : 'leaves';
        $scope = ApprovalPolicy::approvalScope($user);
        $leaves = new LeaveRequestRepository($this->pdo);
        $corrections = new CorrectionRepository($this->pdo);
        $pendingLeaves = $leaves->search($scope + ['status' => 'pending'], 200, 0, 'r.start_date, r.id');
        $service = new LeaveService($this->pdo, $this->workplace, $this->audit);
        $balances = [];
        foreach ($pendingLeaves as $l) {
            if ($l['category'] === 'paid' && !isset($balances[(int) $l['user_id']])) {
                $balances[(int) $l['user_id']] = $service->balance((int) $l['user_id']);
            }
        }
        $history = [];
        if ($tab === 'history') {
            $history = array_merge(
                array_map(static fn ($r) => $r + ['kind' => 'leave'], $leaves->search($scope + ['statuses' => ['approved', 'rejected']], 30, 0, 'r.decided_at DESC')),
                array_map(static fn ($r) => $r + ['kind' => 'correction'], $corrections->search($scope + ['status' => 'approved'], 15, 0, 'c.decided_at DESC')),
                array_map(static fn ($r) => $r + ['kind' => 'correction'], $corrections->search($scope + ['status' => 'rejected'], 15, 0, 'c.decided_at DESC')),
            );
            usort($history, static fn ($a, $b) => strcmp((string) $b['decided_at'], (string) $a['decided_at']));
            $history = array_slice($history, 0, 40);
        }
        return $this->view('approvals/index', [
            'title' => '承認',
            'tab' => $tab,
            'leaves' => $pendingLeaves,
            'corrections' => $corrections->search($scope + ['status' => 'pending'], 200, 0, 'c.work_date, c.id'),
            'balances' => $balances,
            'history' => $history,
        ]);
    }
}
