<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Paginator;
use App\Domain\Duration;
use App\Domain\RequestStatus;

/**
 * テンプレート用の小さなヘルパー関数。HTML に出力する値は必ず e() を通すこと。
 */

if (!function_exists('e')) {
    /** HTML エスケープ (属性値にも使える) */
    function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        }
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

/** HTML 属性に入れる JSON */
function json_attr(mixed $value): string
{
    return e(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
}

/** 分 → "7:30" */
function hm(int|string|null $minutes, string $empty = ''): string
{
    if ($minutes === null || $minutes === '') {
        return $empty;
    }
    return Duration::format((int) $minutes);
}

/** 日時 → "09:05" (日付が勤務日と違えば "翌 01:30") */
function clock(?string $datetime, ?string $workDate = null): string
{
    if ($datetime === null || $datetime === '') {
        return '';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return '';
    }
    $prefix = ($workDate !== null && date('Y-m-d', $ts) > $workDate) ? '翌 ' : '';
    return $prefix . date('H:i', $ts);
}

const WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

/** "2026-04-01" → "2026/04/01 (水)" */
function wdate(?string $date, bool $withYear = true): string
{
    if ($date === null || $date === '') {
        return '';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return '';
    }
    return date($withYear ? 'Y/m/d' : 'n/j', $ts) . ' (' . WEEKDAYS[(int) date('w', $ts)] . ')';
}

/** "2026-04-01 09:00:00" → "2026/04/01 09:00" */
function sdatetime(?string $dt): string
{
    if ($dt === null || $dt === '') {
        return '';
    }
    $ts = strtotime($dt);
    return $ts === false ? '' : date('Y/m/d H:i', $ts);
}

/** "2026-04" → "2026年4月" */
function jmonth(string $ym): string
{
    $ts = strtotime($ym . '-01');
    return $ts === false ? '' : date('Y年n月', $ts);
}

/** 休暇日数の表示: 1.0 → "1"、0.5 → "0.5" */
function days(float|int|string|null $d): string
{
    return rtrim(rtrim(number_format((float) $d, 1, '.', ''), '0'), '.');
}

/** ページ固有の JavaScript を登録する (レイアウトの最後で読み込む) */
function use_script(string ...$srcs): void
{
    foreach ($srcs as $src) {
        App\Core\View::addScript($src);
    }
}

/** CSRF トークンの hidden input */
function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
}

function selected(mixed $a, mixed $b): string
{
    return (string) $a === (string) $b ? ' selected' : '';
}

function checked(mixed $value): string
{
    return $value ? ' checked' : '';
}

/** クエリ文字列を組み立てる (空の値は省く) */
function query_string(array $params): string
{
    $params = array_filter($params, static fn ($v) => $v !== null && $v !== '');
    return $params ? '?' . http_build_query($params) : '';
}

/** 項目の下に出すエラーメッセージ */
function field_error(array $errors, string $key): string
{
    return isset($errors[$key])
        ? '<p class="field-error" id="err-' . e(str_replace('.', '-', $key)) . '">' . e($errors[$key]) . '</p>'
        : '';
}

/** エラーがある項目の属性 (aria-invalid) */
function invalid(array $errors, string $key): string
{
    return isset($errors[$key])
        ? ' aria-invalid="true" aria-describedby="err-' . e(str_replace('.', '-', $key)) . '"'
        : '';
}

/** 現在のパスがナビゲーション項目に該当するか */
function nav_active(string $prefix, bool $exact = false): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($prefix === '/' || $exact) {
        return $path === $prefix ? ' is-active' : '';
    }
    return ($path === $prefix || str_starts_with($path, $prefix . '/')) ? ' is-active' : '';
}

/** 申請状態のバッジ */
function status_badge(string $status): string
{
    $s = RequestStatus::tryFrom($status);
    return $s === null ? '' : badge($s->label(), $s->variant());
}

function badge(string $text, string $variant): string
{
    return '<span class="badge badge-' . e($variant) . '">' . e($text) . '</span>';
}

function is_admin(): bool
{
    return Auth::isAdmin();
}

function can_approve(): bool
{
    return Auth::canApprove();
}

/** ページ送りの HTML */
function pagination(Paginator $p, array $query, string $path): string
{
    if ($p->pages <= 1) {
        return '';
    }
    $html = '<nav class="pagination" aria-label="ページ送り">';
    $link = static fn (int $page, string $label, string $aria = '') => '<a class="page" href="' . e($path . query_string(['page' => $page] + $query)) . '"'
        . ($aria !== '' ? ' aria-label="' . e($aria) . '"' : '') . '>' . $label . '</a>';
    if ($p->page > 1) {
        $html .= $link($p->page - 1, '‹', '前のページ');
    }
    $start = max(1, $p->page - 2);
    $end = min($p->pages, $p->page + 2);
    if ($start > 1) {
        $html .= $link(1, '1') . ($start > 2 ? '<span class="page page-gap">…</span>' : '');
    }
    for ($i = $start; $i <= $end; $i++) {
        $html .= $i === $p->page
            ? '<span class="page is-current" aria-current="page">' . $i . '</span>'
            : $link($i, (string) $i);
    }
    if ($end < $p->pages) {
        $html .= ($end < $p->pages - 1 ? '<span class="page page-gap">…</span>' : '') . $link($p->pages, (string) $p->pages);
    }
    if ($p->page < $p->pages) {
        $html .= $link($p->page + 1, '›', '次のページ');
    }
    return $html . '</nav>';
}

/** 空の状態の表示 */
function empty_state(string $title, string $hint = '', string $actionHtml = ''): string
{
    return '<div class="empty-state">' . icon('inbox') . '<p class="empty-title">' . e($title) . '</p>'
        . ($hint !== '' ? '<p class="muted small">' . e($hint) . '</p>' : '') . $actionHtml . '</div>';
}

/** SVG アイコン (stroke 型、24x24) */
function icon(string $name): string
{
    $paths = [
        'home' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'list' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M14 6l4 4"/>',
        'plane' => '<path d="M10.5 13.5L3 11l1.5-1.5 8 .5 4-4.5a2 2 0 0 1 3 3l-4.5 4 .5 8L14 22l-2.5-7.5"/>',
        'check' => '<path d="M5 12l5 5 9-10"/>',
        'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'inbox' => '<path d="M4 13l2.5-8h11L20 13v6H4z"/><path d="M4 13h5l1 2h4l1-2h5"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.5 3.4-5.5 6.5-5.5s5.7 2 6.5 5.5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.8c1.8.8 3 2.6 3.5 5.2"/>',
        'building' => '<rect x="4" y="3" width="16" height="18" rx="1"/><path d="M9 7h1M14 7h1M9 11h1M14 11h1M9 15h1M14 15h1"/>',
        'flag' => '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
        'gift' => '<rect x="3" y="8" width="18" height="5" rx="1"/><path d="M5 13v8h14v-8M12 8v13M12 8C10 4 6.5 4.5 7.5 7S12 8 12 8zM12 8c2-4 5.5-3.5 4.5-1S12 8 12 8z"/>',
        'bell' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
        'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'download' => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
        'moon' => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'logout' => '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'left' => '<path d="M15 6l-6 6 6 6"/>',
        'right' => '<path d="M9 6l6 6-6 6"/>',
        'alert' => '<path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18h.01"/>',
        'login' => '<path d="M9 4H5v16h4M14 8l4 4-4 4M18 12H8"/>',
        'coffee' => '<path d="M4 9h13v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5z"/><path d="M17 10h1.5a2.5 2.5 0 0 1 0 5H17M8 3v3M12 3v3"/>',
        'play' => '<path d="M7 5l12 7-12 7z"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($paths[$name] ?? '') . '</svg>';
}
