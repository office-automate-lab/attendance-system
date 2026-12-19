<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $post
     * @param array<string,string> $headers 小文字のヘッダー名 => 値
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $headers = [],
        public readonly string $ip = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = '/' . trim(rawurldecode($path), '/');
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($value) && str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
            }
        }
        $post = $_POST;
        if (str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
            $post = self::jsonBody((string) file_get_contents('php://input', false, null, 0, 1048576));
        }
        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $path,
            $_GET,
            $post,
            $headers,
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        );
    }

    /**
     * API 用: JSON の本文 (オブジェクト) をフォームの値と同じ形にそろえる。
     * 数値・真偽値は文字列に、それ以外 (配列・null) は捨てる。壊れた JSON は空として扱う (各項目の検証で 422 になる)。
     *
     * @return array<string,string>
     */
    public static function jsonBody(string $raw): array
    {
        $data = json_decode($raw, true, 4);
        if (!is_array($data) || array_is_list($data)) {
            return [];
        }
        $out = [];
        foreach ($data as $k => $v) {
            if (is_string($v) || is_int($v) || is_float($v)) {
                $out[(string) $k] = (string) $v;
            } elseif (is_bool($v)) {
                $out[(string) $k] = $v ? '1' : '0';
            }
        }
        return $out;
    }

    /** 文字列のクエリ値 (配列などが渡されても文字列にそろえる) */
    public function q(string $key, string $default = ''): string
    {
        $v = $this->query[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }

    /** 正の整数のクエリ値 (不正なら null) */
    public function qInt(string $key): ?int
    {
        $v = $this->q($key);
        return preg_match('/^[1-9]\d{0,9}$/', $v) ? (int) $v : null;
    }

    /** 文字列の POST 値 */
    public function input(string $key, string $default = ''): string
    {
        $v = $this->post[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }

    /** @return array<mixed> */
    public function inputArray(string $key): array
    {
        $v = $this->post[$key] ?? [];
        return is_array($v) ? $v : [];
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function isApi(): bool
    {
        return $this->path === '/api' || str_starts_with($this->path, '/api/');
    }

    /** CSRF トークン: フォームの _token、なければ X-CSRF-Token ヘッダー */
    public function csrfToken(): ?string
    {
        $v = $this->post['_token'] ?? null;
        return is_string($v) ? $v : $this->header('X-CSRF-Token');
    }
}
