<?php

declare(strict_types=1);

namespace App\Repository;

final class GrantRuleRepository extends Repository
{
    /** @return array<int,float> 勤続月数 => 日数 */
    public function map(): array
    {
        $out = [];
        foreach ($this->rows('SELECT service_months, days FROM leave_grant_rules ORDER BY service_months') as $r) {
            $out[(int) $r['service_months']] = (float) $r['days'];
        }
        return $out;
    }

    /** @param array<int,float> $rules */
    public function replace(array $rules): void
    {
        $this->run('DELETE FROM leave_grant_rules');
        $st = $this->pdo->prepare('INSERT INTO leave_grant_rules (service_months, days) VALUES (:m, :d)');
        foreach ($rules as $m => $d) {
            $st->execute(['m' => $m, 'd' => $d]);
        }
    }
}
