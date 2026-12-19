<?php

declare(strict_types=1);

namespace App\Repository;

final class DepartmentRepository extends Repository
{
    /** @return list<array<string,mixed>> */
    public function list(bool $activeOnly = false): array
    {
        return $this->rows(
            'SELECT d.*, (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id AND u.is_active = 1) AS member_count
             FROM departments d' . ($activeOnly ? ' WHERE d.is_active = 1' : '') . ' ORDER BY d.is_active DESC, d.sort_order, d.id'
        );
    }

    /** @return array<int,string> id => 名称 (有効な部署) */
    public function options(): array
    {
        $out = [];
        foreach ($this->list(true) as $d) {
            $out[(int) $d['id']] = (string) $d['name'];
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->one('SELECT * FROM departments WHERE id = :id', ['id' => $id]);
    }

    public function nameExists(string $name, int $exceptId = 0): bool
    {
        return (bool) $this->scalar('SELECT 1 FROM departments WHERE name = :n AND id <> :id', ['n' => $name, 'id' => $exceptId]);
    }

    public function create(string $name, int $sortOrder): int
    {
        $this->run('INSERT INTO departments (name, sort_order) VALUES (:n, :s)', ['n' => $name, 's' => $sortOrder]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $name, int $sortOrder): void
    {
        $this->run('UPDATE departments SET name = :n, sort_order = :s WHERE id = :id', ['n' => $name, 's' => $sortOrder, 'id' => $id]);
    }

    public function setActive(int $id, bool $active): void
    {
        $this->run('UPDATE departments SET is_active = :a WHERE id = :id', ['a' => $active ? 1 : 0, 'id' => $id]);
    }

    public function activeMemberCount(int $id): int
    {
        return (int) $this->scalar('SELECT COUNT(*) FROM users WHERE department_id = :id AND is_active = 1', ['id' => $id]);
    }
}
