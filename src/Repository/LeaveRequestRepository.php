<?php

declare(strict_types=1);

namespace App\Repository;

final class LeaveRequestRepository extends Repository
{
    private const SELECT = 'SELECT r.*, t.name AS type_name, t.category, u.name AS user_name, u.employee_code, u.department_id,
            d.name AS department_name, ap.name AS approver_name
        FROM leave_requests r
        JOIN leave_types t ON t.id = r.leave_type_id
        JOIN users u ON u.id = r.user_id
        LEFT JOIN departments d ON d.id = u.department_id
        LEFT JOIN users ap ON ap.id = r.approver_id';

    /** @param array<string,mixed> $d */
    public function create(array $d): int
    {
        $this->run(
            'INSERT INTO leave_requests (user_id, leave_type_id, start_date, end_date, unit, days, reason)
             VALUES (:u, :t, :s, :e, :unit, :days, :reason)',
            [
                'u' => $d['user_id'], 't' => $d['leave_type_id'], 's' => $d['start_date'], 'e' => $d['end_date'],
                'unit' => $d['unit'], 'days' => $d['days'], 'reason' => $d['reason'],
            ]
        );
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string,mixed>|null */
    public function find(int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            return $this->one(
                'SELECT r.*, t.category FROM leave_requests r JOIN leave_types t ON t.id = r.leave_type_id WHERE r.id = :id FOR UPDATE',
                ['id' => $id]
            );
        }
        return $this->one(self::SELECT . ' WHERE r.id = :id', ['id' => $id]);
    }

    /** 期間が重なる申請中・承認済みの申請 @return list<array<string,mixed>> */
    public function overlapping(int $userId, string $start, string $end): array
    {
        return $this->rows(
            "SELECT r.*, t.name AS type_name FROM leave_requests r JOIN leave_types t ON t.id = r.leave_type_id
             WHERE r.user_id = :u AND r.status IN ('pending', 'approved') AND r.start_date <= :e AND r.end_date >= :s",
            ['u' => $userId, 's' => $start, 'e' => $end]
        );
    }

    /** 申請中の有給の日数 (残日数の予約分) */
    public function pendingPaidDays(int $userId): float
    {
        return (float) $this->scalar(
            "SELECT COALESCE(SUM(r.days), 0) FROM leave_requests r JOIN leave_types t ON t.id = r.leave_type_id
             WHERE r.user_id = :u AND r.status = 'pending' AND t.category = 'paid'",
            ['u' => $userId]
        );
    }

    public function decide(int $id, string $status, int $approverId, string $comment): void
    {
        $this->run(
            'UPDATE leave_requests SET status = :s, approver_id = :a, decided_at = NOW(), decision_comment = :c WHERE id = :id',
            ['s' => $status, 'a' => $approverId, 'c' => $comment, 'id' => $id]
        );
    }

    public function cancel(int $id): void
    {
        $this->run("UPDATE leave_requests SET status = 'cancelled', cancelled_at = NOW() WHERE id = :id", ['id' => $id]);
    }

    /**
     * @param array{user_id?:int, status?:string, department_id?:?int, exclude_user_id?:int, leave_type_id?:?int,
     *              from?:string, to?:string, keyword?:string} $f
     * @return array{0:string,1:array<string,mixed>}
     */
    private function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];
        $map = [
            'user_id' => ['r.user_id = :uid', 'uid'], 'department_id' => ['u.department_id = :dept', 'dept'],
            'status' => ['r.status = :status', 'status'], 'exclude_user_id' => ['r.user_id <> :ex', 'ex'],
            'leave_type_id' => ['r.leave_type_id = :type', 'type'],
            // 期間が重なるもの
            'from' => ['r.end_date >= :from', 'from'], 'to' => ['r.start_date <= :to', 'to'],
        ];
        foreach ($map as $key => [$cond, $param]) {
            if (isset($f[$key]) && $f[$key] !== '' && $f[$key] !== null) {
                $w[] = $cond;
                $p[$param] = $f[$key];
            }
        }
        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(u.name LIKE :kw1 OR u.employee_code LIKE :kw2)';
            $p['kw1'] = $p['kw2'] = self::like($f['keyword']);
        }
        if (isset($f['statuses'])) {
            $w[] = "r.status IN ('" . implode("','", array_intersect($f['statuses'], ['pending', 'approved', 'rejected', 'cancelled'])) . "')";
        }
        return [implode(' AND ', $w), $p];
    }

    /** @param array<string,mixed> $f */
    public function count(array $f): int
    {
        [$w, $p] = $this->where($f);
        return (int) $this->scalar("SELECT COUNT(*) FROM leave_requests r JOIN users u ON u.id = r.user_id WHERE {$w}", $p);
    }

    /** @param array<string,mixed> $f @return list<array<string,mixed>> */
    public function search(array $f, int $limit = 50, int $offset = 0, string $order = 'r.created_at DESC, r.id DESC'): array
    {
        [$w, $p] = $this->where($f);
        return $this->rows(self::SELECT . " WHERE {$w} ORDER BY {$order} LIMIT {$limit} OFFSET {$offset}", $p);
    }

    /**
     * カレンダー・勤務実績用: 期間に重なる申請中・承認済みの休暇
     * @param array<string,mixed> $f
     * @return list<array<string,mixed>>
     */
    public function inPeriod(string $from, string $to, array $f = []): array
    {
        return $this->search($f + ['from' => $from, 'to' => $to, 'statuses' => ['pending', 'approved']], 2000, 0, 'r.start_date, u.employee_code');
    }

    /**
     * 部署別の取得日数 (承認済み、開始日が期間内) @return list<array{department_id:int, category:string, days:float}>
     */
    public function takenByDepartment(string $from, string $to): array
    {
        return array_map(static fn (array $r) => [
            'department_id' => (int) $r['department_id'], 'category' => (string) $r['category'], 'days' => (float) $r['days'],
        ], $this->rows(
            "SELECT u.department_id, t.category, SUM(r.days) AS days
             FROM leave_requests r JOIN leave_types t ON t.id = r.leave_type_id JOIN users u ON u.id = r.user_id
             WHERE r.status = 'approved' AND r.start_date BETWEEN :f AND :t AND u.department_id IS NOT NULL
             GROUP BY u.department_id, t.category",
            ['f' => $from, 't' => $to]
        ));
    }

    /** 社員ごと・区分ごとの取得日数 (承認済み、開始日が期間内) @return array<int,array<string,float>> */
    public function takenByUser(string $from, string $to): array
    {
        $out = [];
        foreach ($this->rows(
            "SELECT r.user_id, t.category, SUM(r.days) AS days FROM leave_requests r JOIN leave_types t ON t.id = r.leave_type_id
             WHERE r.status = 'approved' AND r.start_date BETWEEN :f AND :t GROUP BY r.user_id, t.category",
            ['f' => $from, 't' => $to]
        ) as $r) {
            $out[(int) $r['user_id']][(string) $r['category']] = (float) $r['days'];
        }
        return $out;
    }
}
