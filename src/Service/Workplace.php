<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Clock;
use App\Domain\WorkCalendar;
use App\Domain\WorkRules;
use App\Repository\HolidayRepository;
use App\Repository\SettingRepository;
use PDO;

/**
 * 会社の設定 (システム設定・就業ルール・会社カレンダー) をまとめて読み込む。1 リクエスト内ではキャッシュする。
 */
final class Workplace
{
    /** @var array<string,string>|null */
    private ?array $settings = null;
    private ?WorkRules $rules = null;
    private ?WorkCalendar $calendar = null;

    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<string,string> */
    public function settings(): array
    {
        return $this->settings ??= (new SettingRepository($this->pdo))->values();
    }

    public function setting(string $key, string $default = ''): string
    {
        return $this->settings()[$key] ?? $default;
    }

    public function rules(): WorkRules
    {
        return $this->rules ??= WorkRules::fromSettings($this->settings());
    }

    public function calendar(): WorkCalendar
    {
        return $this->calendar ??= new WorkCalendar($this->rules()->weeklyHolidays, (new HolidayRepository($this->pdo))->map());
    }

    /** 設定を変えたあとに読み直す */
    public function reload(): void
    {
        $this->settings = null;
        $this->rules = null;
        $this->calendar = null;
    }

    /** 日付の切り替え時刻 (既定 5 時)。それより前の打刻は前日の勤務として扱う */
    public function dayChangeHour(): int
    {
        $h = $this->setting('day_change_hour', '5');
        return preg_match('/^([0-9]|1[0-2])$/', $h) ? (int) $h : 5;
    }

    /** 勤務日 (日付の切り替え時刻を考慮した「今日」) */
    public function businessDate(?\DateTimeImmutable $now = null): string
    {
        $now ??= Clock::now();
        return $now->modify('-' . $this->dayChangeHour() . ' hours')->format('Y-m-d');
    }

    public function companyName(): string
    {
        return $this->setting('company_name', 'サンプル株式会社');
    }
}
