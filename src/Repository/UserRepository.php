<?php

declare(strict_types=1);

namespace App\Repository;

final class UserRepository extends Repository
{
    public const MAX_FAILED = 5;
    public const LOCK_MINUTES = 15;

    private const COLUMNS = 'u.id, u.employee_code, u.name, u.name_kana, u.email, u.role, u.department_id, u.hire_date,
        u.is_active, u.session_version, u.last_login_at, u.locked_until, d.name AS department_name';

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->one('SELECT ' . self::COLUMNS . ' FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.id = :id', ['id' => $id]);
    }

    /** 申請・承認・付与の前に社員単位でロックを取る (同じ社員の処理を 1 つずつ実行し、残日数や重複の確認を正しくする) */
    public function lock(int $id): void
    {
        $this->scalar('SELECT id FROM users WHERE id = :id FOR UPDATE', ['id' => $id]);
    }

    /** @return array<string,mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->one('SELECT * FROM users WHERE email = :email', ['email' => $email]);
    }

    /**
     * @param array{keyword?:string, department_id?:?int, role?:string, status?:string} $f
     * @return array{0:string, 1:array<string,mixed>}
     */
    private function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];
        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(u.name LIKE :kw1 OR u.name_kana LIKE :kw2 OR u.email LIKE :kw3 OR u.employee_code LIKE :kw4)';
            $like = self::like($f['keyword']);
            $p += ['kw1' => $like, 'kw2' => $like, 'kw3' => $like, 'kw4' => $like];
        }
        if (($f['department_id'] ?? null) !== null) {
            $w[] = 'u.department_id = :dept';
            $p['dept'] = $f['department_id'];
        }
        if (($f['role'] ?? '') !== '') {
            $w[] = 'u.role = :role';
            $p['role'] = $f['role'];
        }
        if (($f['status'] ?? '') === 'active') {
            $w[] = 'u.is_active = 1';
        } elseif (($f['status'] ?? '') === 'inactive') {
            $w[] = 'u.is_active = 0';
        }
        return [implode(' AND ', $w), $p];
    }

    /** @param array<string,mixed> $f */
    public function count(array $f): int
    {
        [$w, $p] = $this->where($f);
        return (int) $this->scalar("SELECT COUNT(*) FROM users u WHERE {$w}", $p);
    }

    /** @param array<string,mixed> $f @return list<array<string,mixed>> */
    public function search(array $f, int $limit, int $offset): array
    {
        [$w, $p] = $this->where($f);
        return $this->rows(
            'SELECT ' . self::COLUMNS . " FROM users u LEFT JOIN departments d ON d.id = u.department_id
             WHERE {$w} ORDER BY u.is_active DESC, u.employee_code LIMIT {$limit} OFFSET {$offset}",
            $p
        );
    }

    /** 在籍中の社員 (部署で絞り込み可) @return list<array<string,mixed>> */
    public function active(?int $departmentId = null): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.is_active = 1';
        $p = [];
        if ($departmentId !== null) {
            $sql .= ' AND u.department_id = :dept';
            $p['dept'] = $departmentId;
        }
        return $this->rows($sql . ' ORDER BY d.sort_order, u.employee_code', $p);
    }

    /** @param array<string,mixed> $d */
    public function create(array $d, string $password): int
    {
        $this->run(
            'INSERT INTO users (employee_code, name, name_kana, email, password_hash, role, department_id, hire_date)
             VALUES (:code, :name, :kana, :email, :hash, :role, :dept, :hire)',
            [
                'code' => $d['employee_code'], 'name' => $d['name'], 'kana' => $d['name_kana'], 'email' => $d['email'],
                'hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => $d['role'],
                'dept' => $d['department_id'], 'hire' => $d['hire_date'],
            ]
        );
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $d */
    public function update(int $id, array $d): void
    {
        $this->run(
            'UPDATE users SET employee_code = :code, name = :name, name_kana = :kana, email = :email, role = :role,
                department_id = :dept, hire_date = :hire WHERE id = :id',
            [
                'code' => $d['employee_code'], 'name' => $d['name'], 'kana' => $d['name_kana'], 'email' => $d['email'],
                'role' => $d['role'], 'dept' => $d['department_id'], 'hire' => $d['hire_date'], 'id' => $id,
            ]
        );
    }

    /** 無効化すると session_version を上げ、ログイン中のセッションも無効にする */
    public function setActive(int $id, bool $active): void
    {
        $this->run(
            'UPDATE users SET is_active = :a, session_version = session_version + 1 WHERE id = :id',
            ['a' => $active ? 1 : 0, 'id' => $id]
        );
    }

    public function emailExists(string $email, ?int $exceptId = null): bool
    {
        return (bool) $this->scalar(
            'SELECT 1 FROM users WHERE email = :email AND id <> :id',
            ['email' => $email, 'id' => $exceptId ?? 0]
        );
    }

    public function codeExists(string $code, ?int $exceptId = null): bool
    {
        return (bool) $this->scalar(
            'SELECT 1 FROM users WHERE employee_code = :code AND id <> :id',
            ['code' => $code, 'id' => $exceptId ?? 0]
        );
    }

    public function countActiveAdmins(): int
    {
        return (int) $this->scalar("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1");
    }

    public function recordFailure(int $id): void
    {
        $this->run(
            // MySQL の UPDATE は左から順に評価されるため、2 つ目の式の failed_login_count は加算後の値
            'UPDATE users SET failed_login_count = failed_login_count + 1,
                locked_until = IF(failed_login_count >= :max, NOW() + INTERVAL :min MINUTE, locked_until)
             WHERE id = :id',
            ['max' => self::MAX_FAILED, 'min' => self::LOCK_MINUTES, 'id' => $id]
        );
    }

    public function recordSuccess(int $id, ?string $rehash): void
    {
        $this->run(
            'UPDATE users SET failed_login_count = 0, locked_until = NULL, last_login_at = NOW()' .
            ($rehash !== null ? ', password_hash = :hash' : '') . ' WHERE id = :id',
            $rehash !== null ? ['hash' => $rehash, 'id' => $id] : ['id' => $id]
        );
    }

    /** パスワードを変え、session_version を上げる (他の端末のセッションを無効にする)。新しい版数を返す */
    public function updatePassword(int $id, string $password): int
    {
        $this->run('UPDATE users SET password_hash = :hash, session_version = session_version + 1 WHERE id = :id', [
            'hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $id,
        ]);
        return (int) $this->scalar('SELECT session_version FROM users WHERE id = :id', ['id' => $id]);
    }

    public function passwordHash(int $id): ?string
    {
        $v = $this->scalar('SELECT password_hash FROM users WHERE id = :id', ['id' => $id]);
        return is_string($v) ? $v : null;
    }

    public function unlock(int $id): void
    {
        $this->run('UPDATE users SET failed_login_count = 0, locked_until = NULL WHERE id = :id', ['id' => $id]);
    }
}
