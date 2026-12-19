<?php

declare(strict_types=1);

namespace App;

use App\Controller\Admin\AnnouncementController;
use App\Controller\Admin\AuditLogController;
use App\Controller\Admin\DepartmentController;
use App\Controller\Admin\GrantController;
use App\Controller\Admin\HolidayController;
use App\Controller\Admin\SettingController;
use App\Controller\Admin\UserController;
use App\Controller\ApiController;
use App\Controller\ApprovalController;
use App\Controller\AttendanceController;
use App\Controller\AuthController;
use App\Controller\CorrectionController;
use App\Controller\DashboardController;
use App\Controller\LeaveController;
use App\Controller\ReportController;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use App\Repository\UserRepository;
use App\Service\AuditLogger;
use App\Service\ServiceException;
use App\Service\Workplace;

final class App
{
    public const MANAGERS = ['approver', 'admin'];
    public const ADMIN = ['admin'];

    private Router $router;

    public function __construct()
    {
        date_default_timezone_set(Config::get('APP_TIMEZONE', 'Asia/Tokyo') ?? 'Asia/Tokyo');
        mb_internal_encoding('UTF-8');
        $this->router = self::routes();
    }

    /**
     * URL と権限の対応表。roles を省略したものはログインした全員が使える。
     * 権限のない URL は 403 (API は JSON) を返す。
     */
    public static function routes(): Router
    {
        $r = new Router();
        $public = ['auth' => false];
        $managers = ['roles' => self::MANAGERS];
        $admin = ['roles' => self::ADMIN];

        // 認証
        $r->get('/login', [AuthController::class, 'showLogin'], $public);
        $r->post('/login', [AuthController::class, 'login'], $public);
        $r->post('/logout', [AuthController::class, 'logout']);
        $r->get('/account/password', [AuthController::class, 'showPassword']);
        $r->post('/account/password', [AuthController::class, 'changePassword']);

        // ダッシュボード・勤怠
        $r->get('/', [DashboardController::class, 'index']);
        $r->get('/attendance', [AttendanceController::class, 'index']);
        $r->get('/attendance/monthly', [AttendanceController::class, 'monthly']);
        $r->get('/attendance/monthly/export', [AttendanceController::class, 'export']);
        $r->get('/corrections', [CorrectionController::class, 'index']);
        $r->get('/corrections/new', [CorrectionController::class, 'create']);
        $r->post('/corrections', [CorrectionController::class, 'store']);
        $r->post('/corrections/{id}/cancel', [CorrectionController::class, 'cancel']);

        // 休暇
        $r->get('/leaves', [LeaveController::class, 'index']);
        $r->get('/leaves/new', [LeaveController::class, 'create']);
        $r->post('/leaves', [LeaveController::class, 'store']);
        $r->get('/leaves/calendar', [LeaveController::class, 'calendar']);
        $r->get('/leaves/{id}', [LeaveController::class, 'show']);
        $r->post('/leaves/{id}/cancel', [LeaveController::class, 'cancel']);

        // 承認者・管理者
        $r->get('/approvals', [ApprovalController::class, 'index'], $managers);
        $r->get('/reports/attendance', [ReportController::class, 'attendance'], $managers);
        $r->get('/reports/attendance/export', [ReportController::class, 'attendanceExport'], $managers);
        $r->get('/reports/leaves', [ReportController::class, 'leaves'], $managers);
        $r->get('/reports/leaves/export', [ReportController::class, 'leavesExport'], $managers);

        // 管理者
        $r->get('/admin/users', [UserController::class, 'index'], $admin);
        $r->get('/admin/users/new', [UserController::class, 'create'], $admin);
        $r->post('/admin/users', [UserController::class, 'store'], $admin);
        $r->get('/admin/users/{id}/edit', [UserController::class, 'edit'], $admin);
        $r->post('/admin/users/{id}', [UserController::class, 'update'], $admin);
        $r->post('/admin/users/{id}/deactivate', [UserController::class, 'deactivate'], $admin);
        $r->post('/admin/users/{id}/activate', [UserController::class, 'activate'], $admin);
        $r->post('/admin/users/{id}/unlock', [UserController::class, 'unlock'], $admin);
        $r->post('/admin/users/{id}/reset-password', [UserController::class, 'resetPassword'], $admin);
        $r->get('/admin/departments', [DepartmentController::class, 'index'], $admin);
        $r->post('/admin/departments', [DepartmentController::class, 'store'], $admin);
        $r->post('/admin/departments/{id}', [DepartmentController::class, 'update'], $admin);
        $r->post('/admin/departments/{id}/toggle', [DepartmentController::class, 'toggle'], $admin);
        $r->get('/admin/holidays', [HolidayController::class, 'index'], $admin);
        $r->post('/admin/holidays', [HolidayController::class, 'store'], $admin);
        $r->post('/admin/holidays/{id}/delete', [HolidayController::class, 'delete'], $admin);
        $r->get('/admin/leave-grants', [GrantController::class, 'index'], $admin);
        $r->get('/admin/leave-grants/{id}', [GrantController::class, 'show'], $admin);
        $r->post('/admin/leave-grants/run', [GrantController::class, 'run'], $admin);
        $r->post('/admin/leave-grants/manual', [GrantController::class, 'manual'], $admin);
        $r->post('/admin/leave-grants/rules', [GrantController::class, 'rules'], $admin);
        $r->get('/admin/announcements', [AnnouncementController::class, 'index'], $admin);
        $r->get('/admin/announcements/new', [AnnouncementController::class, 'create'], $admin);
        $r->post('/admin/announcements', [AnnouncementController::class, 'store'], $admin);
        $r->get('/admin/announcements/{id}/edit', [AnnouncementController::class, 'edit'], $admin);
        $r->post('/admin/announcements/{id}', [AnnouncementController::class, 'update'], $admin);
        $r->post('/admin/announcements/{id}/delete', [AnnouncementController::class, 'delete'], $admin);
        $r->get('/admin/audit-logs', [AuditLogController::class, 'index'], $admin);
        $r->get('/admin/audit-logs/export', [AuditLogController::class, 'export'], $admin);
        $r->get('/admin/settings', [SettingController::class, 'index'], $admin);
        $r->post('/admin/settings', [SettingController::class, 'save'], $admin);
        $r->post('/admin/leave-types', [SettingController::class, 'storeLeaveType'], $admin);
        $r->post('/admin/leave-types/{id}', [SettingController::class, 'updateLeaveType'], $admin);

        // API (JSON)。画面と同じセッションで認証し、POST は X-CSRF-Token ヘッダーを確認する
        $r->get('/api/me', [ApiController::class, 'me']);
        $r->get('/api/attendance/today', [ApiController::class, 'attendanceToday']);
        $r->post('/api/attendance/punch', [ApiController::class, 'punch']);
        $r->get('/api/leaves/calendar', [ApiController::class, 'calendar']);
        $r->get('/api/dashboard/overtime', [ApiController::class, 'overtime']);
        $r->get('/api/dashboard/department-leaves', [ApiController::class, 'departmentLeaves']);
        $r->get('/api/approvals', [ApiController::class, 'approvals'], $managers);
        $r->post('/api/approvals/leaves/{id}/approve', [ApiController::class, 'approveLeave'], $managers);
        $r->post('/api/approvals/leaves/{id}/reject', [ApiController::class, 'rejectLeave'], $managers);
        $r->post('/api/approvals/corrections/{id}/approve', [ApiController::class, 'approveCorrection'], $managers);
        $r->post('/api/approvals/corrections/{id}/reject', [ApiController::class, 'rejectCorrection'], $managers);
        return $r;
    }

    public function handle(Request $request): Response
    {
        try {
            Session::start();
            AuditLogger::setIp($request->ip);
            $expired = $this->loadUser();
            [$handler, $params, $options] = $this->router->match($request->method, $request->path);

            if (($options['auth'] ?? true) && !Auth::check()) {
                if ($request->isApi()) {
                    throw new HttpException(401);
                }
                if ($expired) {
                    Session::flash('warning', '一定時間操作がなかったため、ログアウトしました。もう一度ログインしてください。');
                }
                return Response::redirect('/login');
            }
            if (isset($options['roles']) && !Auth::hasAnyRole($options['roles'])) {
                throw HttpException::forbidden();
            }
            if ($request->isPost() && !Csrf::verify($request->csrfToken())) {
                throw new HttpException(419);
            }
            [$class, $method] = $handler;
            $controller = new $class(Database::connection());
            return $controller->{$method}($request, array_map('intval', $params));
        } catch (HttpException $e) {
            return $request->isApi() ? Response::jsonError($e->status, $e->getMessage()) : $this->errorPage($e->status, $e->getMessage());
        } catch (ServiceException $e) {
            // 画面のコントローラーで扱わなかった業務エラー
            return $request->isApi() ? Response::jsonError($e->status, $e->getMessage(), $e->fields) : $this->errorPage($e->status, $e->getMessage());
        } catch (\Throwable $e) {
            error_log('[attendance-system] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            $message = Config::get('APP_ENV') === 'development'
                ? 'システムエラー: ' . $e->getMessage()
                : 'システムエラーが発生しました。時間をおいて再度お試しください。';
            return $request->isApi() ? Response::jsonError(500, $message) : $this->errorPage(500, $message);
        }
    }

    /**
     * セッションからユーザーを読み込む。無効化・パスワード変更 (session_version の不一致)・一定時間の無操作でログアウトする。
     * @return bool 無操作でログアウトした場合 true
     */
    private function loadUser(): bool
    {
        $id = Auth::sessionUserId();
        if ($id === null) {
            Auth::setUser(null);
            return false;
        }
        $pdo = Database::connection();
        $user = (new UserRepository($pdo))->find($id);
        $timeout = (new Workplace($pdo))->rules()->sessionTimeoutMinutes * 60;
        $last = (int) ($_SESSION['last_activity'] ?? 0);
        $expired = $last > 0 && time() - $last > $timeout;
        if ($user === null || !(int) $user['is_active'] || (int) $user['session_version'] !== (int) ($_SESSION['session_version'] ?? 0) || $expired) {
            Auth::setUser(null);
            Session::destroy();
            Session::start();
            return $expired;
        }
        $_SESSION['last_activity'] = time();
        Auth::setUser($user);
        return false;
    }

    private function errorPage(int $status, string $message): Response
    {
        $layout = Auth::check() ? 'layout' : 'layout-guest';
        return Response::html(View::render('error', ['title' => 'エラー', 'status' => $status, 'message' => $message], $layout), $status);
    }
}
