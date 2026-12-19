<?php

declare(strict_types=1);

namespace App\Repository;

final class LeaveTypeRepository extends Repository
{
    /** @return list<array<string,mixed>> */
    public function list(bool $activeOnly = false): array
    {
        return $this->rows('SELECT * FROM leave_types' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, id');
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->one('SELECT * FROM leave_types WHERE id = :id', ['id' => $id]);
    }

    public function nameExists(string $name, int $exceptId = 0): bool
    {
        return (bool) $this->scalar('SELECT 1 FROM leave_types WHERE name = :n AND id <> :id', ['n' => $name, 'id' => $exceptId]);
    }

    public function create(string $name, bool $isPaid, bool $allowHalf, int $sortOrder): int
    {
        $this->run(
            "INSERT INTO leave_types (name, category, is_paid, allow_half_day, sort_order) VALUES (:n, 'special', :p, :h, :s)",
            ['n' => $name, 'p' => $isPaid ? 1 : 0, 'h' => $allowHalf ? 1 : 0, 's' => $sortOrder]
        );
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $name, bool $isPaid, bool $allowHalf, int $sortOrder, bool $active): void
    {
        $this->run(
            'UPDATE leave_types SET name = :n, is_paid = :p, allow_half_day = :h, sort_order = :s, is_active = :a WHERE id = :id',
            ['n' => $name, 'p' => $isPaid ? 1 : 0, 'h' => $allowHalf ? 1 : 0, 's' => $sortOrder, 'a' => $active ? 1 : 0, 'id' => $id]
        );
    }
}
