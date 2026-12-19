<?php

declare(strict_types=1);

namespace App\Core;

/**
 * 入力検証。エラーは「項目名 => メッセージ」で集め、画面では項目の下、API では fields に入れて返す。
 */
final class Validator
{
    /** @var array<string,string> */
    private array $errors = [];

    /** @param array<string,mixed> $data */
    public function __construct(private array $data)
    {
    }

    /** 前後の空白・制御文字を除く (改行は残す) */
    public static function text(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        return trim(str_replace("\r\n", "\n", $value));
    }

    /** 全角英数字・記号を半角にする (社員番号・時刻・日付向け) */
    public static function ascii(mixed $value): string
    {
        $s = mb_convert_kana(self::text($value), 'as', 'UTF-8');
        return str_replace(['ー', '－', '―', '‐', '−', '：'], ['-', '-', '-', '-', '-', ':'], $s);
    }

    public function value(string $field): string
    {
        $v = $this->data[$field] ?? '';
        return is_string($v) ? $v : '';
    }

    public function required(string $field, string $label): self
    {
        if ($this->value($field) === '') {
            $this->add($field, "{$label}を入力してください。");
        }
        return $this;
    }

    public function maxLength(string $field, int $max, string $label): self
    {
        if (mb_strlen($this->value($field)) > $max) {
            $this->add($field, "{$label}は{$max}文字以内で入力してください。");
        }
        return $this;
    }

    public function email(string $field, string $label = 'メールアドレス'): self
    {
        $v = $this->value($field);
        if ($v !== '' && (filter_var($v, FILTER_VALIDATE_EMAIL) === false || strlen($v) > 190)) {
            $this->add($field, "{$label}の形式が正しくありません。");
        }
        return $this;
    }

    public function date(string $field, string $label, bool $required = true): self
    {
        $v = $this->value($field);
        if ($v === '') {
            if ($required) {
                $this->add($field, "{$label}を入力してください。");
            }
            return $this;
        }
        if (!self::isValidDate($v)) {
            $this->add($field, "{$label}は正しい日付で入力してください。");
        }
        return $this;
    }

    /** 時刻 HH:MM (00:00〜23:59) */
    public function time(string $field, string $label, bool $required = true): self
    {
        $v = $this->value($field);
        if ($v === '') {
            if ($required) {
                $this->add($field, "{$label}を入力してください。");
            }
            return $this;
        }
        if (!self::isValidTime($v)) {
            $this->add($field, "{$label}は 09:00 の形式で入力してください。");
        }
        return $this;
    }

    /** @param list<string|int> $allowed */
    public function in(string $field, array $allowed, string $label): self
    {
        if (!in_array($this->value($field), array_map('strval', $allowed), true)) {
            $this->add($field, "{$label}の選択が正しくありません。");
        }
        return $this;
    }

    /** 整数 (min〜max) */
    public function integer(string $field, int $min, int $max, string $label): self
    {
        $v = $this->value($field);
        if (!preg_match('/^-?\d{1,9}$/', $v) || (int) $v < $min || (int) $v > $max) {
            $this->add($field, "{$label}は{$min}〜{$max}の整数で入力してください。");
        }
        return $this;
    }

    /** 0.5 刻みの日数 (min〜max) */
    public function halfStep(string $field, float $min, float $max, string $label): self
    {
        $v = $this->value($field);
        if (!preg_match('/^\d{1,3}(\.[05])?$/', $v) || (float) $v < $min || (float) $v > $max) {
            $this->add($field, sprintf('%sは%s〜%sの範囲で、0.5 日単位で入力してください。', $label, $min, $max));
        }
        return $this;
    }

    public function regex(string $field, string $pattern, string $message): self
    {
        $v = $this->value($field);
        if ($v !== '' && !preg_match($pattern, $v)) {
            $this->add($field, $message);
        }
        return $this;
    }

    public function add(string $field, string $message): void
    {
        $this->errors[$field] ??= $message;
    }

    public function has(string $field): bool
    {
        return isset($this->errors[$field]);
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** @return array<string,string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public static function isValidDate(string $v): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[1] >= 2000 && (int) $m[1] <= 2099;
    }

    public static function isValidTime(string $v): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v);
    }

    public static function isValidMonth(string $v): bool
    {
        return (bool) preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', $v);
    }
}
