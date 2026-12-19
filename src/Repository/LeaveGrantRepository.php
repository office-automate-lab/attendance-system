<?php

declare(strict_types=1);

namespace App\Repository;

final class LeaveGrantRepository extends Repository
{
    /** @return list<array<string,mixed>> */
    public function forUser(int $userId, bool $forUpdate = false): array
    {
        return $this->rows(
            'SELECT g.*, c.name AS created_by_name FROM leave_grants g LEFT JOIN users c ON c.id = g.created_by
             WHERE g.user_id = :u ORDER BY g.grant_date, g.id' . ($forUpdate ? ' FOR UPDATE' : ''),
            ['u' => $userId]
        );
    }

    /** @return list<int> 自動付与済みの段階 (勤続月数) */
    public function grantedMonths(int $userId): array
    {
        return array_map('intval', array_column($this->rows(
            "SELECT service_months FROM leave_grants WHERE user_id = :u AND kind = 'auto'",
            ['u' => $userId]
        ), 'service_months'));
    }

    /** @param array<string,mixed> $d */
    public function create(array $d): int
    {
        $this->run(
            'INSERT INTO leave_grants (user_id, grant_date, expires_on, days, kind, service_months, note, created_by)
             VALUES (:u, :g, :e, :days, :kind, :m, :note, :by)',
            [
                'u' => $d['user_id'], 'g' => $d['grant_date'], 'e' => $d['expires_on'], 'days' => $d['days'],
                'kind' => $d['kind'], 'm' => $d['service_months'], 'note' => $d['note'], 'by' => $d['created_by'],
            ]
        );
        return (int) $this->pdo->lastInsertId();
    }

    public function addUsed(int $grantId, float $days): void
    {
        $this->run('UPDATE leave_grants SET used_days = used_days + :d WHERE id = :id', ['d' => $days, 'id' => $grantId]);
    }

    public function insertUsage(int $requestId, int $grantId, float $days): void
    {
        $this->run(
            'INSERT INTO leave_usages (leave_request_id, leave_grant_id, days) VALUES (:r, :g, :d)',
            ['r' => $requestId, 'g' => $grantId, 'd' => $days]
        );
    }

    /** @return list<array<string,mixed>> */
    public function usagesForRequest(int $requestId): array
    {
        return $this->rows('SELECT * FROM leave_usages WHERE leave_request_id = :r', ['r' => $requestId]);
    }

    public function deleteUsages(int $requestId): void
    {
        $this->run('DELETE FROM leave_usages WHERE leave_request_id = :r', ['r' => $requestId]);
    }

    /**
     * 全社員の残日数 (基準日に有効な付与の合計 − 使用) と、90 日以内に失効する残り
     * @return array<int,array{granted:float, used:float, remaining:float, expiring:float}>
     */
    public function balances(string $asOf): array
    {
        $out = [];
        foreach ($this->rows(
            'SELECT user_id, SUM(days) AS granted, SUM(used_days) AS used,
                    SUM(CASE WHEN expires_on <= DATE_ADD(:a3, INTERVAL 90 DAY) THEN days - used_days ELSE 0 END) AS expiring
             FROM leave_grants WHERE grant_date <= :a1 AND expires_on >= :a2 GROUP BY user_id',
            ['a1' => $asOf, 'a2' => $asOf, 'a3' => $asOf]
        ) as $r) {
            $out[(int) $r['user_id']] = [
                'granted' => (float) $r['granted'], 'used' => (float) $r['used'],
                'remaining' => (float) $r['granted'] - (float) $r['used'], 'expiring' => (float) $r['expiring'],
            ];
        }
        return $out;
    }
}
