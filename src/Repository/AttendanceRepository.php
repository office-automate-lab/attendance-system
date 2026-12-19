<?php

declare(strict_types=1);

namespace App\Repository;

final class AttendanceRepository extends Repository
{
    /** @return array<string,mixed>|null */
    public function findByUserDate(int $userId, string $date, bool $forUpdate = false): ?array
    {
        return $this->one(
            'SELECT * FROM attendance_records WHERE user_id = :u AND work_date = :d' . ($forUpdate ? ' FOR UPDATE' : ''),
            ['u' => $userId, 'd' => $date]
        );
    }

    /** 退勤していない最新の勤務 (日をまたぐ勤務の退勤に使う) @return array<string,mixed>|null */
    /** 指定日より前で、退勤が打刻されていない最新の勤怠 (打刻漏れの警告用) */
    public function latestOpenBefore(int $userId, string $date): ?array
    {
        return $this->one(
            'SELECT * FROM attendance_records WHERE user_id = :u AND work_date < :d AND clock_in IS NOT NULL AND clock_out IS NULL
             ORDER BY work_date DESC LIMIT 1',
            ['u' => $userId, 'd' => $date]
        );
    }

    public function insertClockIn(int $userId, string $date, string $clockIn): int
    {
        $this->run(
            'INSERT INTO attendance_records (user_id, work_date, clock_in) VALUES (:u, :d, :c)',
            ['u' => $userId, 'd' => $date, 'c' => $clockIn]
        );
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $fields 列名 => 値 (列名はコード内の固定値のみ) */
    public function update(int $id, array $fields): void
    {
        $allowed = ['clock_in', 'clock_out', 'break_minutes', 'break_started_at', 'work_minutes', 'overtime_minutes',
            'holiday_work_minutes', 'applied_break_minutes', 'source'];
        $sets = [];
        $params = ['id' => $id];
        foreach ($fields as $col => $value) {
            if (!in_array($col, $allowed, true)) {
                throw new \InvalidArgumentException("更新できない列です: {$col}");
            }
            $sets[] = "{$col} = :{$col}";
            $params[$col] = $value;
        }
        $this->run('UPDATE attendance_records SET ' . implode(', ', $sets) . ' WHERE id = :id', $params);
    }

    /** @param array<string,mixed> $fields */
    public function insertFull(int $userId, string $date, array $fields): int
    {
        $this->run(
            'INSERT INTO attendance_records (user_id, work_date, clock_in, clock_out, break_minutes, work_minutes,
                overtime_minutes, holiday_work_minutes, applied_break_minutes, source)
             VALUES (:u, :d, :ci, :co, :br, :w, :o, :h, :ab, :src)',
            [
                'u' => $userId, 'd' => $date, 'ci' => $fields['clock_in'], 'co' => $fields['clock_out'],
                'br' => $fields['break_minutes'], 'w' => $fields['work_minutes'], 'o' => $fields['overtime_minutes'],
                'h' => $fields['holiday_work_minutes'], 'ab' => $fields['applied_break_minutes'], 'src' => $fields['source'],
            ]
        );
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string,array<string,mixed>> work_date => 行 */
    public function forUserBetween(int $userId, string $from, string $to): array
    {
        $out = [];
        foreach ($this->rows(
            'SELECT * FROM attendance_records WHERE user_id = :u AND work_date BETWEEN :f AND :t ORDER BY work_date',
            ['u' => $userId, 'f' => $from, 't' => $to]
        ) as $r) {
            $out[(string) $r['work_date']] = $r;
        }
        return $out;
    }

    /**
     * 社員ごとの月間集計 (勤怠一覧)
     * @param array{department_id?:?int, keyword?:string, user_ids?:list<int>} $f
     * @return list<array<string,mixed>>
     */
    public function summaryByUser(string $from, string $to, array $f, ?int $limit = null, int $offset = 0): array
    {
        [$w, $p] = $this->userFilter($f);
        $sql = "SELECT u.id, u.employee_code, u.name, d.name AS department_name,
                    COUNT(a.id) AS days_worked,
                    COALESCE(SUM(a.work_minutes), 0) AS work_minutes,
                    COALESCE(SUM(a.overtime_minutes), 0) AS overtime_minutes,
                    COALESCE(SUM(a.holiday_work_minutes), 0) AS holiday_work_minutes,
                    COALESCE(SUM(a.clock_in IS NOT NULL AND a.clock_out IS NULL AND a.work_date < CURDATE()), 0) AS missing_clock_out
                FROM users u
                LEFT JOIN departments d ON d.id = u.department_id
                LEFT JOIN attendance_records a ON a.user_id = u.id AND a.work_date BETWEEN :f AND :t
                WHERE {$w}
                GROUP BY u.id, u.employee_code, u.name, d.name, d.sort_order
                ORDER BY d.sort_order, u.employee_code";
        if ($limit !== null) {
            $sql .= " LIMIT {$limit} OFFSET {$offset}";
        }
        return $this->rows($sql, $p + ['f' => $from, 't' => $to]);
    }

    /** @param array<string,mixed> $f */
    public function countUsers(array $f): int
    {
        [$w, $p] = $this->userFilter($f);
        return (int) $this->scalar("SELECT COUNT(*) FROM users u WHERE {$w}", $p);
    }

    /** @param array<string,mixed> $f @return array{0:string,1:array<string,mixed>} */
    private function userFilter(array $f): array
    {
        $w = ['u.is_active = 1'];
        $p = [];
        if (($f['department_id'] ?? null) !== null) {
            $w[] = 'u.department_id = :dept';
            $p['dept'] = $f['department_id'];
        }
        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(u.name LIKE :kw1 OR u.employee_code LIKE :kw2)';
            $p['kw1'] = $p['kw2'] = self::like($f['keyword']);
        }
        return [implode(' AND ', $w), $p];
    }

    /** 月ごとの残業 (分)。userIds が null なら全社 @param list<int>|null $userIds @return array<string,int> 'Y-m' => 分 */
    public function monthlyOvertime(?array $userIds, string $from, string $to): array
    {
        $p = ['f' => $from, 't' => $to];
        $in = '';
        if ($userIds !== null) {
            if ($userIds === []) {
                return [];
            }
            $keys = [];
            foreach (array_values($userIds) as $i => $id) {
                $keys[] = ':u' . $i;
                $p['u' . $i] = $id;
            }
            $in = ' AND user_id IN (' . implode(',', $keys) . ')';
        }
        $out = [];
        foreach ($this->rows(
            "SELECT DATE_FORMAT(work_date, '%Y-%m') AS ym, SUM(overtime_minutes) AS m FROM attendance_records
             WHERE work_date BETWEEN :f AND :t{$in} GROUP BY ym",
            $p
        ) as $r) {
            $out[(string) $r['ym']] = (int) $r['m'];
        }
        return $out;
    }

    /** 指定日の勤怠 (本日の出勤状況) @return array<int,array<string,mixed>> user_id => 行 */
    public function byDate(string $date): array
    {
        $out = [];
        foreach ($this->rows('SELECT * FROM attendance_records WHERE work_date = :d', ['d' => $date]) as $r) {
            $out[(int) $r['user_id']] = $r;
        }
        return $out;
    }
}
