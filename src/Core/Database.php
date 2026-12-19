<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * PDO 接続。プリペアドステートメントのエミュレーションを無効にし、
 * 値は必ずプレースホルダーで渡す (SQL インジェクション対策)。接続情報は環境変数から読む。
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = self::connect(Config::get('DB_NAME', 'attendance'));
        }
        return self::$pdo;
    }

    /** テストなどで接続を差し替える */
    public static function setConnection(?PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function connect(?string $dbName): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;%scharset=utf8mb4',
            Config::get('DB_HOST', '127.0.0.1'),
            Config::get('DB_PORT', '3306'),
            $dbName !== null ? 'dbname=' . $dbName . ';' : ''
        );
        $pdo = new PDO($dsn, Config::get('DB_USER', 'attendance'), Config::get('DB_PASSWORD', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
        $pdo->exec("SET time_zone = '+09:00'");
        return $pdo;
    }

    /** schema.sql と initial-data.sql を実行する (何度実行しても既存データは消えない) */
    public static function migrate(PDO $pdo): void
    {
        foreach (['database/schema.sql', 'database/initial-data.sql'] as $file) {
            $sql = file_get_contents(Config::rootPath($file));
            if ($sql === false) {
                throw new \RuntimeException("{$file} を読み込めません");
            }
            foreach (self::splitStatements($sql) as $statement) {
                $pdo->exec($statement);
            }
        }
    }

    /** @return list<string> */
    public static function splitStatements(string $sql): array
    {
        $lines = array_filter(
            preg_split('/\r\n|\n|\r/', $sql) ?: [],
            static fn (string $l) => !str_starts_with(ltrim($l), '--')
        );
        $parts = array_map('trim', explode(';', implode("\n", $lines)));
        return array_values(array_filter($parts, static fn (string $p) => $p !== ''));
    }

    /**
     * トランザクション内で処理を実行する。例外が出たらロールバックして投げ直す。
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public static function transaction(PDO $pdo, callable $fn): mixed
    {
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
