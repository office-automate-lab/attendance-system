<?php

declare(strict_types=1);

namespace App\Repository;

final class AuditLogRepository extends Repository
{
    public function insert(?int $userId, string $userName, string $action, string $targetType, ?int $targetId, string $summary, string $ip): void
    {
        $this->run(
            'INSERT INTO audit_logs (user_id, user_name, action, target_type, target_id, summary, ip_address, created_at)
             VALUES (:u, :n, :a, :tt, :ti, :s, :ip, :t)',
            ['u' => $userId, 'n' => mb_substr($userName, 0, 50), 'a' => $action, 'tt' => $targetType, 'ti' => $targetId,
             's' => mb_substr($summary, 0, 255), 'ip' => substr($ip, 0, 45), 't' => \App\Core\Clock::now()->format('Y-m-d H:i:s')]
        );
    }

    /** @param array{keyword?:string, action?:string, from?:string, to?:string, user_id?:?int} $f @return array{0:string,1:array<string,mixed>} */
    private function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];
        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(l.user_name LIKE :kw1 OR l.summary LIKE :kw2)';
            $p['kw1'] = $p['kw2'] = self::like($f['keyword']);
        }
        if (($f['action'] ?? '') !== '') {
            $w[] = 'l.action LIKE :action';
            $p['action'] = addcslashes($f['action'], '%_\\') . '%';
        }
        if (($f['from'] ?? '') !== '') {
            $w[] = 'l.created_at >= :from';
            $p['from'] = $f['from'] . ' 00:00:00';
        }
        if (($f['to'] ?? '') !== '') {
            $w[] = 'l.created_at <= :to';
            $p['to'] = $f['to'] . ' 23:59:59';
        }
        if (($f['user_id'] ?? null) !== null) {
            $w[] = 'l.user_id = :uid';
            $p['uid'] = $f['user_id'];
        }
        return [implode(' AND ', $w), $p];
    }

    /** @param array<string,mixed> $f */
    public function count(array $f): int
    {
        [$w, $p] = $this->where($f);
        return (int) $this->scalar("SELECT COUNT(*) FROM audit_logs l WHERE {$w}", $p);
    }

    /** @param array<string,mixed> $f @return list<array<string,mixed>> */
    public function search(array $f, int $limit, int $offset = 0): array
    {
        [$w, $p] = $this->where($f);
        return $this->rows("SELECT l.* FROM audit_logs l WHERE {$w} ORDER BY l.created_at DESC, l.id DESC LIMIT {$limit} OFFSET {$offset}", $p);
    }
}
