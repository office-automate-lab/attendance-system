<?php

declare(strict_types=1);

namespace App\Core;

/**
 * 小さなルーター。パスの {id} は数字だけに一致する。
 * オプション:
 *   auth  … false ならログイン不要 (既定 true)
 *   roles … 利用できる権限の一覧 (省略時は全員)。画面・API ごとにここで制御する
 */
final class Router
{
    /** @var list<array{string,string,array{class-string,string},array<string,mixed>}> */
    private array $routes = [];

    /** @param array{class-string,string} $handler @param array<string,mixed> $options */
    public function get(string $pattern, array $handler, array $options = []): void
    {
        $this->routes[] = ['GET', $pattern, $handler, $options];
    }

    /** @param array{class-string,string} $handler @param array<string,mixed> $options */
    public function post(string $pattern, array $handler, array $options = []): void
    {
        $this->routes[] = ['POST', $pattern, $handler, $options];
    }

    /** @return array{array{class-string,string}, array<string,string>, array<string,mixed>} */
    public function match(string $method, string $path): array
    {
        $methodMismatch = false;
        foreach ($this->routes as [$m, $pattern, $handler, $options]) {
            $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>\d+)', $pattern) . '$#';
            if (!preg_match($regex, $path, $matches)) {
                continue;
            }
            if ($m !== $method) {
                $methodMismatch = true;
                continue;
            }
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            return [$handler, $params, $options];
        }
        throw new HttpException($methodMismatch ? 405 : 404);
    }

    /** ドキュメント・テスト用: 登録済みルートの一覧 @return list<array{method:string,path:string,roles:list<string>|null,auth:bool}> */
    public function all(): array
    {
        return array_map(static fn (array $r) => [
            'method' => $r[0], 'path' => $r[1],
            'roles' => $r[3]['roles'] ?? null, 'auth' => $r[3]['auth'] ?? true,
        ], $this->routes);
    }
}
