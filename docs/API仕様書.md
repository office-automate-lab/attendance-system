# API 仕様書

画面の JavaScript (打刻・承認・休暇カレンダー・ダッシュボードのグラフ) が使う JSON API です。実装は [src/Controller/ApiController.php](../src/Controller/ApiController.php)、URL と権限は [src/App.php](../src/App.php) の `App::routes()` です。

## 1. 共通の仕様

| 項目 | 内容 |
|---|---|
| ベース URL | `http://localhost:8080` (Docker で起動した場合) |
| 認証 | ログイン画面で作ったセッション (Cookie `ATTSESSID`)。API キーやトークン認証はありません |
| CSRF | POST には `X-CSRF-Token` ヘッダーが必要です。値は各画面の `<meta name="csrf-token">` にあります |
| リクエストの本文 | `application/x-www-form-urlencoded` (画面はこちら) または `application/json` (オブジェクト。値は文字列・数値・真偽値) |
| 文字コード | UTF-8 |
| 日時の形式 | 日付 `YYYY-MM-DD`、日時 `YYYY-MM-DD HH:MM:SS` (日本時間) |

### 成功時

```json
{ "ok": true, "data": { ... }, "message": "出勤を打刻しました (09:02)。" }
```

`message` は POST のときだけ付きます (画面のトーストにそのまま表示します)。

### エラー時

```json
{
  "ok": false,
  "error": {
    "code": "validation_failed",
    "status": 422,
    "message": "入力内容を確認してください。",
    "fields": { "type": "打刻の種類が正しくありません。" }
  }
}
```

| HTTP | `code` | 起きる場面 |
|---|---|---|
| 400 | `bad_request` | リクエストの形式が正しくない |
| 401 | `unauthenticated` | ログインしていない、セッションが切れた、無効化された |
| 403 | `forbidden` | 権限がない (一般社員が承認 API を呼んだ、他部署の申請を承認しようとした、自分の申請を承認しようとした) |
| 404 | `not_found` | URL がない、申請が存在しない |
| 405 | `method_not_allowed` | GET の URL に POST した、など |
| 409 | `conflict` | 状態が合わない (二重の出勤、既に処理済みの申請、残日数の不足) |
| 419 | `csrf_token_mismatch` | `X-CSRF-Token` がない・違う |
| 422 | `validation_failed` | 入力の誤り。`fields` に項目ごとのメッセージ |
| 500 | `server_error` | 予期しないエラー (詳細はサーバーのログだけに記録) |

## 2. 一覧

| メソッド | URL | 権限 | 内容 |
|---|---|---|---|
| GET | `/api/me` | 全員 | ログイン中の社員 |
| GET | `/api/attendance/today` | 全員 | 今日の打刻状態 |
| POST | `/api/attendance/punch` | 全員 | 打刻 |
| GET | `/api/leaves/calendar` | 全員 | 休暇カレンダー (月) |
| GET | `/api/dashboard/overtime` | 全員 | 月別残業時間 (直近 6 か月) |
| GET | `/api/dashboard/department-leaves` | 全員 | 部署別の休暇取得日数 (年) |
| GET | `/api/approvals` | 承認者・管理者 | 承認待ちの一覧 |
| POST | `/api/approvals/leaves/{id}/approve` | 承認者・管理者 | 休暇の承認 |
| POST | `/api/approvals/leaves/{id}/reject` | 承認者・管理者 | 休暇の却下 |
| POST | `/api/approvals/corrections/{id}/approve` | 承認者・管理者 | 勤怠修正の承認 |
| POST | `/api/approvals/corrections/{id}/reject` | 承認者・管理者 | 勤怠修正の却下 |

権限の列は URL 単位の確認です。承認 API ではさらに、申請ごとに「承認者は自部署の申請だけ」「自分の申請は不可」を確認します (403)。

## 3. 各 API

### GET /api/me

```json
{"ok":true,"data":{"id":3,"name":"佐藤 健一","employee_code":"E0002","role":"approver","role_label":"承認者","department":"営業部","can_approve":true}}
```

### GET /api/attendance/today

今日 (日付の切り替え時刻 = 既定 5 時より前は前日) の打刻状態です。

```json
{"ok":true,"data":{"status":"not_started","status_label":"未出勤","work_date":"2026-12-19","clock_in":null,"clock_out":null,"break_minutes":0,"on_break_since":null,"work_minutes":null,"work_label":null,"overtime_minutes":null,"missing_clock_out_date":null,"actions":["clock_in"],"server_time":"2026-12-19 23:34:07"}}
```

| 項目 | 内容 |
|---|---|
| `status` | `not_started` 未出勤 / `working` 勤務中 / `on_break` 休憩中 / `finished` 退勤済み |
| `actions` | 今押せる打刻 (`clock_in` / `break_start` / `break_end` / `clock_out`)。画面はこれでボタンの有効・無効を決めます |
| `work_minutes` | 勤務中は現在までの実働、退勤済みは確定した実働 (分) |
| `missing_clock_out_date` | 前の勤務日に退勤の打刻漏れがあればその日付 (修正申請を促す表示に使う) |
| `server_time` | サーバーの現在時刻 (画面の時計をサーバーに合わせるため) |

### POST /api/attendance/punch

| パラメーター | 必須 | 値 |
|---|---|---|
| `type` | ○ | `clock_in` / `break_start` / `break_end` / `clock_out` |

成功すると上の `today` と同じ形の `data` と、`message` (例: `出勤を打刻しました (09:02)。`) を返します。

| エラー | 例 |
|---|---|
| 409 | 既に出勤している日に `clock_in`、出勤前の `clock_out`、休憩していないのに `break_end` |
| 422 | `type` がない・不正 |

```bash
curl -b cookie.txt -H "X-CSRF-Token: <トークン>" -H "Content-Type: application/json" \
     -d '{"type":"clock_in"}' http://localhost:8080/api/attendance/punch
```

### GET /api/leaves/calendar?month=YYYY-MM&department_id=

| パラメーター | 内容 |
|---|---|
| `month` | 省略時は今月 |
| `department_id` | 管理者だけ有効 (省略時は全社)。一般社員・承認者は常に自部署 |

```json
{"ok":true,"data":{"month":"2027-01","prev":"2026-12","next":"2027-02","today":"2026-12-19",
 "weekly_holidays":[0,6],
 "holidays":{"2027-01-01":"元日","2027-01-11":"成人の日"},
 "events":[{"id":12,"user_name":"鈴木 一郎","department":"営業部","type":"年次有給休暇","category":"paid",
            "start":"2027-01-15","end":"2027-01-18","unit":"full","unit_label":"全日","status":"approved","mine":true}]}}
```

- `weekly_holidays` は定休曜日 (0 = 日曜 … 6 = 土曜)。
- `events` は月と重なる **申請中・承認済み** の休暇です (却下・取消は含みません)。`category` は `paid` / `special` / `absence`。

### GET /api/dashboard/overtime

```json
{"ok":true,"data":{"months":["2026-07","2026-08","2026-09","2026-10","2026-11","2026-12"],
 "labels":["7月","8月","9月","10月","11月","12月"],
 "mine":[0,0,54,54.3,48.9,39.5],"average":[0,0,13.1,13.9,12.8,10.2],
 "average_label":"部署平均 (1 人あたり)","alert_hours":45}}
```

- `mine` は自分の残業時間 (時間、小数 1 桁)。`average` は一般社員・承認者は部署、管理者は全社の 1 人あたり平均。
- `alert_hours` はシステム設定の残業の警告ライン (グラフの基準線)。

### GET /api/dashboard/department-leaves?year=YYYY

```json
{"ok":true,"data":{"year":2026,"departments":[
  {"department":"営業部","headcount":8,"paid":5.5,"special":1,"absence":1,"paid_per_person":0.7}]}}
```

承認済みの休暇の日数を、部署・種類ごとに合計したものです (在籍中の社員だけ)。

### GET /api/approvals

自分が承認できる範囲の承認待ちです。

```json
{"ok":true,"data":{
 "leaves":[{"id":17,"user_name":"田中 翔太","department":"営業部","type":"年次有給休暇","start":"2026-12-28","end":"2026-12-28",
            "unit":"pm","days":0.5,"reason":"引っ越しの立ち会い","created_at":"2026-12-18 15:12:00"}],
 "corrections":[{"id":4,"user_name":"田中 翔太","department":"営業部","work_date":"2026-12-16",
                 "clock_in":"2026-12-16 08:55:00","clock_out":"2026-12-16 18:10:00","break_minutes":60,
                 "before_clock_in":"2026-12-16 08:55:00","before_clock_out":null,"reason":"…","created_at":"…"}]}}
```

### POST /api/approvals/leaves/{id}/approve ・ /reject
### POST /api/approvals/corrections/{id}/approve ・ /reject

| パラメーター | 必須 | 内容 |
|---|---|---|
| `comment` | 却下のときだけ必須 | 500 文字まで。申請者の画面に表示されます |

```json
{"ok":true,"message":"休暇を承認しました。","data":{"id":17,"pending":{"leaves":0,"corrections":1}}}
```

`data.pending` は処理後の承認待ち件数で、画面のバッジの更新に使います。

| エラー | 例 |
|---|---|
| 403 | 他部署の申請、自分の申請、一般社員が呼んだ |
| 404 | 申請が存在しない |
| 409 | 既に承認・却下・取消された申請。休暇の承認時に有給の残日数が足りない |
| 422 | 却下で `comment` が空 |

- 休暇の承認では、期限の近い付与から順に日数を割り当てます (取消すると元の付与に戻ります)。
- 勤怠修正の承認では、申請の時刻でその日の勤怠を作り直し、実働・残業を計算し直します。
- 承認・却下は監査ログに記録されます。

## 4. 画面のフォーム (参考)

JSON API 以外の POST (申請・管理画面) は通常のフォーム送信で、成功すると 303 で画面に戻ります。入力エラーは 422、競合 (期間の重なり・残日数の不足など) は 409 で、どちらも入力内容を残したまま画面を表示し直します。URL の一覧は [画面一覧](画面一覧.md) を参照してください。
