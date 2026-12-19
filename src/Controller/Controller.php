<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Service\AuditLogger;
use App\Service\Workplace;
use PDO;

abstract class Controller
{
    protected Workplace $workplace;
    protected AuditLogger $audit;

    public function __construct(protected PDO $pdo)
    {
        $this->workplace = new Workplace($pdo);
        $this->audit = new AuditLogger($pdo);
    }

    /** @param array<string,mixed> $data */
    protected function view(string $template, array $data = [], int $status = 200): Response
    {
        return View::page($template, $data, $status);
    }

    protected function redirect(string $to, ?string $message = null, string $type = 'success'): Response
    {
        if ($message !== null) {
            Session::flash($type, $message);
        }
        return Response::redirect($to);
    }

    /** @return array<string,mixed> */
    protected function user(): array
    {
        $u = Auth::user();
        if ($u === null) {
            throw new HttpException(401);
        }
        return $u;
    }

    protected function userId(): int
    {
        return Auth::id();
    }

    protected function today(): string
    {
        return $this->workplace->businessDate();
    }

    /** @param array<string,mixed>|null $row @return array<string,mixed> */
    protected function found(?array $row): array
    {
        if ($row === null) {
            throw HttpException::notFound();
        }
        return $row;
    }

    /** "2026-04" 形式の月 (不正・未指定なら今月) */
    protected function month(string $value): string
    {
        return Validator::isValidMonth($value) ? $value : substr($this->today(), 0, 7);
    }

    /** @return array{0:string,1:string} 月の初日と末日 */
    protected static function monthRange(string $ym): array
    {
        $first = $ym . '-01';
        return [$first, date('Y-m-t', (int) strtotime($first))];
    }

    protected static function shiftMonth(string $ym, int $delta): string
    {
        return (new \DateTimeImmutable($ym . '-01'))->modify(($delta >= 0 ? '+' : '') . $delta . ' month')->format('Y-m');
    }
}
