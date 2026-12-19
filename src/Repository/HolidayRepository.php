<?php

declare(strict_types=1);

namespace App\Repository;

final class HolidayRepository extends Repository
{
    /** @return array<string,string> 'Y-m-d' => 名称 */
    public function map(?string $from = null, ?string $to = null): array
    {
        $sql = 'SELECT holiday_date, name FROM holidays';
        $p = [];
        if ($from !== null && $to !== null) {
            $sql .= ' WHERE holiday_date BETWEEN :f AND :t';
            $p = ['f' => $from, 't' => $to];
        }
        $out = [];
        foreach ($this->rows($sql . ' ORDER BY holiday_date', $p) as $r) {
            $out[(string) $r['holiday_date']] = (string) $r['name'];
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function byYear(int $year): array
    {
        return $this->rows(
            'SELECT * FROM holidays WHERE holiday_date BETWEEN :f AND :t ORDER BY holiday_date',
            ['f' => sprintf('%04d-01-01', $year), 't' => sprintf('%04d-12-31', $year)]
        );
    }

    /** @return list<int> 登録のある年 */
    public function years(): array
    {
        return array_map('intval', array_column($this->rows('SELECT DISTINCT YEAR(holiday_date) AS y FROM holidays ORDER BY y'), 'y'));
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->one('SELECT * FROM holidays WHERE id = :id', ['id' => $id]);
    }

    public function exists(string $date): bool
    {
        return (bool) $this->scalar('SELECT 1 FROM holidays WHERE holiday_date = :d', ['d' => $date]);
    }

    public function create(string $date, string $name, string $kind): int
    {
        $this->run('INSERT INTO holidays (holiday_date, name, kind) VALUES (:d, :n, :k)', ['d' => $date, 'n' => $name, 'k' => $kind]);
        return (int) $this->pdo->lastInsertId();
    }

    public function delete(int $id): void
    {
        $this->run('DELETE FROM holidays WHERE id = :id', ['id' => $id]);
    }
}
