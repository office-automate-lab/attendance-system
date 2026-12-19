<?php

declare(strict_types=1);

namespace App\Repository;

final class CorrectionRepository extends Repository
{
    private const SELECT = 'SELECT c.*, u.name AS user_name, u.employee_code, u.department_id, d.name AS department_name,
            ap.name AS approver_name
        FROM attendance_corrections c
        JOIN users u ON u.id = c.user_id
        LEFT JOIN departments d ON d.id = u.department_id
        LEFT JOIN users ap ON ap.id = c.approver_id';

    /** @param array<string,mixed> $d */
    public function create(array $d): int
    {
        $this->run(
            'INSERT INTO attendance_corrections (user_id, work_date, clock_in, clock_out, break_minutes,
                before_clock_in, before_clock_out, before_break_minutes, reason)
             VALUES (:u, :d, :ci, :co, :br, :bci, :bco, :bbr, :reason)',
            [
                'u' => $d['user_id'], 'd' => $d['work_date'], 'ci' => $d['clock_in'], 'co' => $d['clock_out'],
                'br' => $d['break_minutes'], 'bci' => $d['before_clock_in'], 'bco' => $d['before_clock_out'],
                'bbr' => $d['before_break_minutes'], 'reason' => $d['reason'],
            ]
        );
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string,mixed>|null */
    public function find(int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            return $this->one('SELECT * FROM attendance_corrections WHERE id = :id FOR UPDATE', ['id' => $id]);
        }
        return $this->one(self::SELECT . ' WHERE c.id = :id', ['id' => $id]);
    }

    public function hasPending(int $userId, string $date): bool
    {
        return (bool) $this->scalar(
            "SELECT 1 FROM attendance_corrections WHERE user_id = :u AND work_date = :d AND status = 'pending'",
            ['u' => $userId, 'd' => $date]
        );
    }

    /** @return array<string,true> 申請中の日付 */
    public function pendingDates(int $userId, string $from, string $to): array
    {
        $out = [];
        foreach ($this->rows(
            "SELECT work_date FROM attendance_corrections WHERE user_id = :u AND status = 'pending' AND work_date BETWEEN :f AND :t",
            ['u' => $userId, 'f' => $from, 't' => $to]
        ) as $r) {
            $out[(string) $r['work_date']] = true;
        }
        return $out;
    }

    public function decide(int $id, string $status, int $approverId, string $comment): void
    {
        $this->run(
            'UPDATE attendance_corrections SET status = :s, approver_id = :a, decided_at = NOW(), decision_comment = :c WHERE id = :id',
            ['s' => $status, 'a' => $approverId, 'c' => $comment, 'id' => $id]
        );
    }

    public function cancel(int $id): void
    {
        $this->run("UPDATE attendance_corrections SET status = 'cancelled' WHERE id = :id", ['id' => $id]);
    }

    /**
     * @param array{user_id?:int, status?:string, department_id?:?int, exclude_user_id?:int, from?:string, to?:string} $f
     * @return array{0:string,1:array<string,mixed>}
     */
    private function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];
        foreach (['user_id' => 'c.user_id = :uid', 'department_id' => 'u.department_id = :dept', 'status' => 'c.status = :status',
                  'exclude_user_id' => 'c.user_id <> :ex', 'from' => 'c.work_date >= :from', 'to' => 'c.work_date <= :to'] as $key => $cond) {
            if (isset($f[$key]) && $f[$key] !== '' && $f[$key] !== null) {
                $w[] = $cond;
                $p[ltrim(explode(':', $cond)[1], '')] = $f[$key];
            }
        }
        return [implode(' AND ', $w), $p];
    }

    /** @param array<string,mixed> $f */
    public function count(array $f): int
    {
        [$w, $p] = $this->where($f);
        return (int) $this->scalar("SELECT COUNT(*) FROM attendance_corrections c JOIN users u ON u.id = c.user_id WHERE {$w}", $p);
    }

    /** @param array<string,mixed> $f @return list<array<string,mixed>> */
    public function search(array $f, int $limit = 50, int $offset = 0, string $order = 'c.created_at DESC, c.id DESC'): array
    {
        [$w, $p] = $this->where($f);
        return $this->rows(self::SELECT . " WHERE {$w} ORDER BY {$order} LIMIT {$limit} OFFSET {$offset}", $p);
    }
}
