<?php

declare(strict_types=1);

namespace App\Repository;

final class AnnouncementRepository extends Repository
{
    /** 掲載中のお知らせ @return list<array<string,mixed>> */
    public function published(string $today, int $limit = 5): array
    {
        return $this->rows(
            "SELECT * FROM announcements WHERE publish_from <= :t1 AND (publish_until IS NULL OR publish_until >= :t2)
             ORDER BY is_important DESC, publish_from DESC, id DESC LIMIT {$limit}",
            ['t1' => $today, 't2' => $today]
        );
    }

    public function count(): int
    {
        return (int) $this->scalar('SELECT COUNT(*) FROM announcements');
    }

    /** @return list<array<string,mixed>> */
    public function page(int $limit, int $offset): array
    {
        return $this->rows(
            "SELECT a.*, u.name AS created_by_name FROM announcements a LEFT JOIN users u ON u.id = a.created_by
             ORDER BY a.publish_from DESC, a.id DESC LIMIT {$limit} OFFSET {$offset}"
        );
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->one('SELECT * FROM announcements WHERE id = :id', ['id' => $id]);
    }

    /** @param array<string,mixed> $d */
    public function create(array $d, int $userId): int
    {
        $this->run(
            'INSERT INTO announcements (title, body, publish_from, publish_until, is_important, created_by)
             VALUES (:title, :body, :f, :u, :imp, :by)',
            ['title' => $d['title'], 'body' => $d['body'], 'f' => $d['publish_from'], 'u' => $d['publish_until'],
             'imp' => $d['is_important'], 'by' => $userId]
        );
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $d */
    public function update(int $id, array $d): void
    {
        $this->run(
            'UPDATE announcements SET title = :title, body = :body, publish_from = :f, publish_until = :u, is_important = :imp WHERE id = :id',
            ['title' => $d['title'], 'body' => $d['body'], 'f' => $d['publish_from'], 'u' => $d['publish_until'],
             'imp' => $d['is_important'], 'id' => $id]
        );
    }

    public function delete(int $id): void
    {
        $this->run('DELETE FROM announcements WHERE id = :id', ['id' => $id]);
    }
}
