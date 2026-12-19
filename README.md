# 勤怠・休暇管理システム

[![テスト](https://github.com/office-automate-lab/attendance-system/actions/workflows/test.yml/badge.svg)](https://github.com/office-automate-lab/attendance-system/actions/workflows/test.yml)

スマートフォンや PC からの打刻、勤怠の修正申請、有給などの休暇申請と上長の承認、有給の付与と残日数の管理を、ブラウザだけで行える Web システムです。
社員 10〜100 名ほどの中小企業での利用を想定した、自主制作のポートフォリオ作品です (PHP 8 / MySQL / Chart.js / Docker)。

![ダッシュボード](docs/images/dashboard.jpg)

> 掲載しているデータ、会社名、氏名、メールアドレスはすべて架空です。

## 主な機能

- **打刻**: 出勤・休憩開始・休憩終了・退勤。二重打刻の防止、日をまたぐ勤務 (切り替え時刻を設定)、退勤の打刻漏れの通知
- **勤務時間の自動計算**: 実働・残業 (所定超え)・休日労働を 1 分単位で計算。休憩を記録しなかった日の自動控除
- **勤怠修正申請**: 修正前と修正後を並べて申請し、承認されると勤怠に反映して再計算
- **休暇申請**: 年次有給休暇 (全日・午前半休・午後半休)・特別休暇・欠勤。土日・祝日・会社休日を除いた日数を自動計算し、申請後の残日数をその場で表示
- **承認**: 承認者は自部署の申請を承認・却下 (却下は理由必須)。自分の申請は承認できない。取消すると使った有給は元に戻る
- **有給の付与と残日数**: 勤続月数ごとの付与ルールと有効期限を設定し、一括付与 (二重に付与しない)。期限の近い付与から消化
- **一覧と CSV**: 月別勤務実績・勤怠一覧・休暇一覧・監査ログの検索と CSV 出力 (Excel でそのまま開ける)
- **ダッシュボード**: 本日の出勤状況、承認待ち、有給の残日数、月別残業時間と部署別の休暇取得のグラフ、お知らせ
- **管理**: 社員 (登録・無効化・ロック解除・パスワード再設定)、部署、祝日・休日、休暇の種類、お知らせ、システム設定、監査ログ
- **使いやすさ**: 確認ダイアログ、トースト、読み込み表示、二重送信の防止、検索・絞り込み・ページ送り、ライト/ダークモード、スマートフォン対応
- **安全対策**: SQL インジェクション・XSS (CSP)・CSRF 対策、パスワードのハッシュ化とログイン試行の制限、セッション固定対策、全 URL・API での権限確認、トランザクションと行ロックによる残日数の整合性

機能の一覧と確認状況は [docs/機能一覧.md](docs/機能一覧.md) にあります。

## 画面

| 休暇の申請 (日数と残日数をその場で計算) | 承認 (却下は理由必須) |
|---|---|
| ![休暇の申請](docs/images/leave-form.jpg) | ![却下の確認](docs/images/approval-dialog.jpg) |
| **月別勤務実績** | **休暇カレンダー** |
| ![月別勤務実績](docs/images/monthly.jpg) | ![休暇カレンダー](docs/images/calendar.jpg) |
| **勤怠一覧 (残業の多い社員・打刻漏れを強調)** | **有給休暇の付与** |
| ![勤怠一覧](docs/images/reports-attendance.jpg) | ![有給休暇の付与](docs/images/leave-grants.jpg) |
| **監査ログ** | **ダークモード (管理者)** |
| ![監査ログ](docs/images/audit-logs.jpg) | ![ダークモード](docs/images/dashboard-dark.jpg) |

<img src="docs/images/mobile.jpg" alt="スマートフォン表示" width="260">

## 起動方法 (Docker)

```bash
git clone https://github.com/office-automate-lab/attendance-system.git
cd attendance-system
cp .env.example .env      # DB のパスワードを変更してください
docker compose up -d --build
```

http://localhost:8080 を開き、下のデモ用アカウントでログインします。初回は依存パッケージの導入とデモデータの投入に数分かかります。

> この手順での起動とテストは、GitHub Actions (Linux) で変更のたびに自動で確認しています (上のバッジ)。Windows / Mac の Docker Desktop では確認していません。
> Docker を使わない起動方法は [docs/環境構築手順書.md](docs/環境構築手順書.md) にあります。

### デモ用アカウント

| メールアドレス | パスワード | 権限 | 確認できること |
|---|---|---|---|
| `admin@example.com` | `DemoPass2026` | システム管理者 (総務部 山田 花子) | すべての機能、全社の承認・集計・管理 |
| `approver@example.com` | `DemoPass2026` | 承認者 (営業部長 佐藤 健一) | 営業部の申請の承認・却下、営業部の勤怠一覧 |
| `employee@example.com` | `DemoPass2026` | 一般社員 (営業部 鈴木 一郎) | 打刻、退勤漏れの修正申請、休暇申請 |

- デモデータは起動した日を基準に、直近 6 か月分の勤怠、過去と今後の休暇 (承認済み・却下・取消・申請中)、勤怠修正の申請、お知らせを作ります。このほか架空の社員が 11 名 (うち退職者 1 名) います (パスワードは同じ)。
- デモ用の 3 アカウントは、自分で打刻を試せるよう、その日の打刻をしていない状態で始まります。
- 本番で使う場合はデモデータを入れず (`.env` の `AUTO_SEED=0`)、`php bin/create-admin.php` で最初の管理者を作ってください ([環境構築手順書](docs/環境構築手順書.md))。

## 設計で重視したこと

- **有給の残日数が合わなくなる操作を防ぐ。** 申請・承認・取消・付与は、トランザクションの中で社員単位の行ロック (`SELECT … FOR UPDATE`) を取ってから状態を読み直します。同時に承認しても二重に消化されず、2 人目は「既に処理されています」になります。どの付与から何日使ったかを記録し、取消すると元の付与に戻します。
- **画面とサーバーで日数がずれない。** 申請画面の日数の目安 (JavaScript) とサーバーの確定値 (PHP) を、同じ期待値の表 [`tests/fixtures/leave-days.json`](tests/fixtures/leave-days.json) でテストしています。0.5 日の計算は整数 (半日単位) で行います。
- **権限は二重に確認する。** URL ごと (ルーター) と申請ごと (自部署か・本人か) の両方で確認します。全 URL に権限が設定されていることも単体テストで確認しています。
- **時刻を固定してテストする。** 現在時刻は `Clock` から取り、テストとデモデータでは固定します。日付の切り替え (既定 5 時) や「今日」に関わる処理を、実行した日に関係なく同じ結果で確認できます。
- **フレームワークを使わない。** 画面の依存は Chart.js (グラフ) だけで、CDN を使わず同梱しています (CSP の `script-src 'self'` を保つため)。PHP の依存はテスト用の PHPUnit だけです。

## 技術構成

| 分類 | 使用技術 |
|---|---|
| サーバー | PHP 8.2 以上 (確認は 8.3)、PDO |
| データベース | MySQL 8.0 (utf8mb4) |
| 画面 | HTML5 / CSS3 / JavaScript、[Chart.js](https://www.chartjs.org/) 4.6.3 (MIT、[同梱](public/assets/vendor/chart.js/README.md)) |
| テスト | PHPUnit 11、Node.js の test runner |
| 実行環境 | Docker Compose (PHP 8.3 + Apache、MySQL 8.0)、GitHub Actions |

構成は [docs/設計書.md](docs/設計書.md)、テーブルは [docs/ER図.md](docs/ER図.md) を参照してください。

## 検証状況

| 項目 | 状況 |
|---|---|
| 自動テスト | 単体・結合 74 件、E2E (HTTP 経由) 3 件、JavaScript 22 件。Windows 上ですべて成功。Docker Compose 上の結果は [Actions](https://github.com/office-automate-lab/attendance-system/actions/workflows/test.yml) |
| ブラウザでの通し操作 | 打刻 → 勤怠修正・休暇の申請 → 承認・却下 → 残日数と勤怠への反映 → 管理者の一覧・CSV・監査ログまで確認 |
| スマートフォン表示 | ブラウザの画面幅 375px で確認。実機では**未確認** |
| Docker Compose での起動 | GitHub Actions (Linux) で起動からテストまで自動確認。Windows / Mac の Docker Desktop は**未確認** |
| ブラウザの種類 | Chromium 系 (内蔵ブラウザ・Edge) だけで確認。Safari・Firefox は**未確認** |
| 負荷試験 | **未実施** |

実行した結果は [docs/テスト結果.md](docs/テスト結果.md) にあります。

## ドキュメント

| 文書 | 内容 |
|---|---|
| [要件定義書](docs/要件定義書.md) | 目的、権限、機能・画面・セキュリティの要件、対象外 |
| [操作マニュアル](docs/操作マニュアル.md) | 社員・承認者・管理者の使い方 |
| [環境構築手順書](docs/環境構築手順書.md) | Docker での起動、Docker を使わない起動、コマンド、環境変数 |
| [機能一覧](docs/機能一覧.md) | 機能と確認状況 |
| [画面一覧](docs/画面一覧.md) | 画面・URL・権限 |
| [API 仕様書](docs/API仕様書.md) | JSON API とエラーの形式 |
| [設計書](docs/設計書.md) | 構成、業務ルール (勤務時間・休暇日数・付与・承認)、セキュリティ |
| [ER 図](docs/ER図.md) | テーブルの関係 (DB 定義の正本は [database/schema.sql](database/schema.sql)、初期データは [database/initial-data.sql](database/initial-data.sql)) |
| [テスト仕様書](docs/テスト仕様書.md) / [テスト結果](docs/テスト結果.md) | テストの観点と実行結果 |
| [進捗](PROGRESS.md) | 作業の記録 |
| [ポートフォリオ紹介文](docs/ポートフォリオ紹介文.md) | 掲載用の紹介文 |

## 開発者向け

```bash
docker compose exec app composer test            # 単体・結合 (テスト用 DB を使う)
docker compose exec app composer test:e2e        # HTTP 経由の通しテスト (デモ用 DB にテスト用の社員が増えます)
node --test tests/js/*.test.cjs                  # 画面の計算 (Node.js 18 以降)
docker compose exec -u www-data app php bin/seed.php --fresh   # デモデータを入れ直す (Web サーバーと同じユーザーで実行)
```

```text
public/          入口 (index.php)、CSS・JavaScript、同梱の Chart.js
src/Core/        ルーター、セッション、CSRF、入力検証、DB、CSV など
src/Domain/      勤務時間・休暇日数・付与・消化の計算 (DB を使わない)
src/Repository/  SQL (すべてプリペアドステートメント)
src/Service/     打刻・申請・承認・付与などの業務処理 (トランザクション)、権限、監査ログ
src/Controller/  画面と JSON API
templates/       画面のテンプレート
database/        テーブル定義と初期データ
tests/           Unit / Integration / E2E / js / fixtures
```

## 制限と未実装

- **法令への適合は保証しません。** 有給の付与日数・有効期限・残業の集計方法は、会社の規程に合わせて設定・確認して使う前提です。社会保険労務士などの確認は受けていません
- 給与計算・給与ソフトとの連携、深夜労働 (22 時〜5 時) の集計、変形労働時間制・フレックスタイム制には対応していません
- パートタイマーの比例付与 (付与ルールは 1 種類)、時間単位の有給には対応していません
- 承認は 1 段階です。メール通知、シングルサインオン、GPS・IC カードによる打刻はありません
- 有給の一括付与は管理画面から実行します (定期的な自動実行の仕組みはありません)
- 祝日は 2026〜2027 年分を初期データに収録しています。それ以降は管理画面で登録してください

## ライセンス

未設定です。利用や改変を希望する場合は、作者へご連絡ください。
同梱している Chart.js は MIT ライセンスです ([public/assets/vendor/chart.js/LICENSE.md](public/assets/vendor/chart.js/LICENSE.md))。
