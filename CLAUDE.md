# CLAUDE.md — 開発方針

中小企業向け「勤怠・休暇管理システム」(PHP 8 / MySQL / Chart.js / Docker Compose)。
副業案件獲得用のポートフォリオとして GitHub で公開する。将来の顧客納品にも使える品質を基準に判断すること。

## 絶対に守ること

1. **GitHub への公開 (remote 追加・push・リポジトリ作成) は、必ずユーザーの確認後に行う。**
2. 認証情報・個人情報・社名・メールアドレス・ローカルパスをコミットしない。`.env` はコミットしない (`.env.example` のみ)。
   コミット作者は GitHub のユーザー名と非公開用アドレス (noreply) を使う (リポジトリ単位の `git config` で設定済み)。
3. データはすべて**架空** (`example.com`、架空の社名・氏名)。
4. 未実装・未検証の項目は README / `docs/テスト結果.md` に隠さず書く。テスト結果は実際に実行した出力だけを書く。
5. 有給の付与日数などについて「法令に準拠」とは書かない (設定で合わせる前提。システムは保証しない)。
6. 外部ファイル (ライブラリなど) の取得は、ファイル名・入手元・サイズを示してユーザーの了承を得てから。ハッシュを確認し、ライセンスを同梱する。

## 構成

| パス | 役割 |
|---|---|
| `public/` | 公開ディレクトリ。`index.php` (フロントコントローラー・セキュリティヘッダー) と CSS/JS/同梱ライブラリ |
| `src/App.php` | URL と権限の対応表 (`routes()`)、リクエスト処理の流れ |
| `src/Core/` | ルーター・DB・セッション・CSRF・入力検証・CSV などの共通部品 |
| `src/Domain/` | DB に依存しない計算 (勤怠・休暇日数・付与計画・消化の割り当て) |
| `src/Repository/` | SQL はここだけに書く。すべてプリペアドステートメント |
| `src/Service/` | 業務処理。トランザクションと社員単位の行ロック、権限 (`ApprovalPolicy`)、監査ログ |
| `src/Controller/` | 画面と JSON API (`Admin/` は管理者用) |
| `templates/` | 画面テンプレート (PHP)。出力は必ず `e()` でエスケープ |
| `database/` | `schema.sql` (DB 定義)、`initial-data.sql` (初期データ)、`docker-init/` |
| `bin/` | migrate / seed / create-admin / 開発用ルーター |
| `tests/` | PHPUnit (Unit / Integration / E2E) と Node のテスト、共通の期待値 (`fixtures/`) |
| `docs/` | 要件定義・設計・ER 図・画面一覧・機能一覧・API・テスト・マニュアル・環境構築・紹介文 |

## コマンド

```powershell
docker compose up -d --build                     # 起動 (http://localhost:8080)
docker compose exec app composer test            # 単体・結合テスト
docker compose exec app composer test:e2e        # HTTP 経由の通しテスト
docker compose exec -u www-data app php bin/seed.php --fresh   # デモデータを入れ直す
node --test tests/js/leave-days.test.cjs tests/js/calendar-grid.test.cjs
```

## 実装ルール

- 時刻は `App\Core\Clock` から取る (テストとデモデータで固定するため)。`date()`・`time()` を業務処理で直接使わない。
- 勤務日は「日付の切り替え時刻」(既定 5 時) で決める (`Workplace::businessDate`)。
- 休暇日数の計算は `src/Domain/LeaveDayCounter.php` と `public/assets/js/lib/leave-days.js` の 2 か所だけ。両者は `tests/fixtures/leave-days.json` の同じ表でテストする。
- 0.5 日の計算は整数 (半日単位) で行う。浮動小数点で日数を足し引きしない。
- 申請・承認・取消・付与・打刻は `Database::transaction()` の中で、先に `UserRepository::lock()` (SELECT … FOR UPDATE) を取ってから状態を読み直す。
- 権限はルーター (`roles`) と Service (`ApprovalPolicy`) の両方で確認する。見る権限のない申請は 404。
- POST はすべて CSRF トークン必須 (API は `X-CSRF-Token`)。HTML 出力はすべて `e()`。インラインのスクリプト・スタイルは書かない (CSP で禁止)。
- 新しい URL を追加したら `App::routes()` に権限を書く (`CoreTest::testEveryRouteDeclaresAccess` が確認する)。
- 社員は削除せず無効化。監査ログは画面から変更・削除できない。
- 色: ティール基調。ライト/ダーク両対応 (CSS 変数)。グラフの色も CSS 変数から読む。
- 確認は `window.confirm` ではなく `App.confirm` (`<dialog>`)。

## 進め方

機能単位で「実装 → テスト → コミット」。コミット後に `PROGRESS.md` を更新する。
コミットメッセージは日本語、`feat:` `fix:` `test:` `docs:` の接頭辞を付ける。
