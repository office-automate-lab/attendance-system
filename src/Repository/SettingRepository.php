<?php

declare(strict_types=1);

namespace App\Repository;

final class SettingRepository extends Repository
{
    /** @return array<string,string> */
    public function values(): array
    {
        $out = [];
        foreach ($this->rows('SELECT setting_key, setting_value FROM settings') as $r) {
            $out[(string) $r['setting_key']] = (string) $r['setting_value'];
        }
        return $out;
    }

    /** @param array<string,string> $values */
    public function save(array $values): void
    {
        $st = $this->pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        foreach ($values as $k => $v) {
            $st->execute(['k' => $k, 'v' => $v]);
        }
    }
}
