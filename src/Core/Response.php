<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    /** @param array<string,string> $headers */
    public function __construct(
        public readonly string $body = '',
        public readonly int $status = 200,
        public readonly array $headers = [],
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public static function redirect(string $location): self
    {
        return new self('', 303, ['Location' => $location]);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self(
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $status,
            ['Content-Type' => 'application/json; charset=UTF-8', 'Cache-Control' => 'no-store']
        );
    }

    /** API のエラーコード (HTTP ステータスと対応) */
    public const ERROR_CODES = [
        400 => 'bad_request', 401 => 'unauthenticated', 403 => 'forbidden', 404 => 'not_found', 405 => 'method_not_allowed',
        409 => 'conflict', 419 => 'csrf_token_mismatch', 422 => 'validation_failed', 500 => 'server_error',
    ];

    /** API のエラー: {"ok":false,"error":{"code":"conflict","status":409,"message":..,"fields":{..}}} */
    public static function jsonError(int $status, string $message, array $fields = []): self
    {
        $error = ['code' => self::ERROR_CODES[$status] ?? 'error', 'status' => $status, 'message' => $message];
        if ($fields !== []) {
            $error['fields'] = $fields;
        }
        return self::json(['ok' => false, 'error' => $error], $status);
    }

    /** CSV などのダウンロード。日本語ファイル名は RFC 5987 形式で送る。 */
    public static function download(string $content, string $contentType, string $filename): self
    {
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?? '';
        $ascii = trim(preg_replace('/_+(\.[A-Za-z0-9]+)$/', '$1', $ascii) ?? '', '_');
        if ($ascii === '' || str_starts_with($ascii, '.')) {
            $ascii = 'download' . $ascii;
        }
        return new self($content, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** 標準外のコード (419) も含め、理由句を付けて送る。Apache は理由句のない未知のコードを 500 に変えるため */
    public const REASONS = [
        200 => 'OK', 201 => 'Created', 302 => 'Found', 303 => 'See Other', 400 => 'Bad Request', 401 => 'Unauthorized',
        403 => 'Forbidden', 404 => 'Not Found', 405 => 'Method Not Allowed', 409 => 'Conflict', 413 => 'Content Too Large',
        419 => 'Page Expired', 422 => 'Unprocessable Content', 429 => 'Too Many Requests', 500 => 'Internal Server Error',
    ];

    public function send(): void
    {
        $protocol = preg_match('#^HTTP/\d(\.\d)?$#', (string) ($_SERVER['SERVER_PROTOCOL'] ?? '')) ? $_SERVER['SERVER_PROTOCOL'] : 'HTTP/1.1';
        header(sprintf('%s %d %s', $protocol, $this->status, self::REASONS[$this->status] ?? 'Status'), true, $this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->body;
    }
}
