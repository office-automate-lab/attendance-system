<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Response;
use App\Repository\AnnouncementRepository;
use App\Service\AttendanceService;
use App\Service\DashboardService;
use App\Service\LeaveService;

final class DashboardController extends Controller
{
    public function index(Request $req): Response
    {
        $user = $this->user();
        $dash = new DashboardService($this->pdo, $this->workplace);
        return $this->view('dashboard', [
            'title' => 'ダッシュボード',
            'state' => (new AttendanceService($this->pdo, $this->workplace, $this->audit))->state((int) $user['id']),
            'today' => $dash->todayStatus($user),
            'approvals' => can_approve() ? $dash->pendingApprovals($user) : null,
            'mine' => $dash->myPending((int) $user['id']),
            'balance' => (new LeaveService($this->pdo, $this->workplace, $this->audit))->balance((int) $user['id']),
            'announcements' => (new AnnouncementRepository($this->pdo))->published($this->today()),
            'year' => (int) substr($this->today(), 0, 4),
        ]);
    }
}
