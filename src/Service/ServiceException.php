<?php

declare(strict_types=1);

namespace App\Service;

/**
 * 業務上の理由で処理できないとき (残日数不足・重複・処理済みなど) の例外。
 * メッセージはそのまま利用者に表示する。fields は入力項目ごとのエラー。
 */
final class ServiceException extends \RuntimeException
{
    /** @param array<string,string> $fields */
    public function __construct(string $message, public readonly array $fields = [], public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    /** @param array<string,string> $fields */
    public static function invalid(array $fields, string $message = '入力内容を確認してください。'): self
    {
        return new self($message, $fields, 422);
    }

    public static function conflict(string $message): self
    {
        return new self($message, [], 409);
    }
}
