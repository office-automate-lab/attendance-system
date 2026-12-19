<?php

declare(strict_types=1);

namespace App\Core;

/** 一覧のページ送り。page は 1 始まり。 */
final class Paginator
{
    public readonly int $page;
    public readonly int $pages;

    public function __construct(public readonly int $total, int $page, public readonly int $perPage = 20)
    {
        $this->pages = max(1, (int) ceil($total / max(1, $perPage)));
        $this->page = min(max(1, $page), $this->pages);
    }

    public static function fromRequest(Request $req, int $total, int $perPage = 20): self
    {
        return new self($total, $req->qInt('page') ?? 1, $perPage);
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    public function from(): int
    {
        return $this->total === 0 ? 0 : $this->offset() + 1;
    }

    public function to(): int
    {
        return min($this->total, $this->offset() + $this->perPage);
    }
}
