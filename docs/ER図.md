# ER 図

テーブル定義の正本は [database/schema.sql](../database/schema.sql)、初期データは [database/initial-data.sql](../database/initial-data.sql) です。
GitHub では下の図がそのまま描画されます (Mermaid)。

```mermaid
erDiagram
  departments ||--o{ users : "所属"
  users ||--o{ attendance_records : "勤怠 (1日1行)"
  users ||--o{ attendance_corrections : "修正を申請"
  users |o--o{ attendance_corrections : "承認・却下"
  users ||--o{ leave_requests : "休暇を申請"
  users |o--o{ leave_requests : "承認・却下"
  leave_types ||--o{ leave_requests : "種別"
  users ||--o{ leave_grants : "有給の付与"
  leave_grants ||--o{ leave_usages : "消化"
  leave_requests ||--o{ leave_usages : "どの付与から使ったか"
  users |o--o{ announcements : "登録"

  departments {
    int id PK
    varchar name UK
    int sort_order
    bool is_active
  }
  users {
    int id PK
    varchar employee_code UK "社員番号"
    varchar name
    varchar email UK
    varchar password_hash "bcrypt"
    enum role "employee / approver / admin"
    int department_id FK
    date hire_date "有給の付与基準"
    bool is_active "削除せず無効化"
    int failed_login_count
    datetime locked_until
    int session_version "他端末のログアウト用"
  }
  attendance_records {
    int id PK
    int user_id FK
    date work_date "UK(user_id, work_date)"
    datetime clock_in
    datetime clock_out
    int break_minutes "記録した休憩"
    datetime break_started_at "休憩中なら開始時刻"
    int work_minutes "実働"
    int overtime_minutes "残業"
    int holiday_work_minutes "休日労働"
    int applied_break_minutes "自動控除を含む休憩"
    enum source "punch / correction"
  }
  attendance_corrections {
    int id PK
    int user_id FK
    date work_date
    datetime clock_in
    datetime clock_out
    int break_minutes
    datetime before_clock_in "申請時点の値"
    datetime before_clock_out
    varchar reason
    enum status "pending / approved / rejected / cancelled"
    int approver_id FK
    bigint pending_key UK "申請中は1日1件"
  }
  leave_types {
    int id PK
    varchar code UK "paid_leave / absence / NULL"
    varchar name UK
    enum category "paid / special / absence"
    bool allow_half_day
    bool is_active
  }
  leave_requests {
    int id PK
    int user_id FK
    int leave_type_id FK
    date start_date
    date end_date
    enum unit "full / am / pm"
    decimal days "営業日のみ, 0.5刻み"
    enum status "pending / approved / rejected / cancelled"
    int approver_id FK
    varchar decision_comment
  }
  leave_grant_rules {
    int id PK
    int service_months UK "勤続月数"
    decimal days
  }
  leave_grants {
    int id PK
    int user_id FK
    date grant_date
    date expires_on
    decimal days
    decimal used_days "CHECK used_days <= days"
    enum kind "auto / manual"
    int service_months "UK(user_id, kind, service_months)"
  }
  leave_usages {
    int id PK
    int leave_request_id FK
    int leave_grant_id FK
    decimal days
  }
  holidays {
    int id PK
    date holiday_date UK
    varchar name
    enum kind "national / company"
  }
  settings {
    varchar setting_key PK
    varchar setting_value
  }
  announcements {
    int id PK
    varchar title
    text body
    date publish_from
    date publish_until
    bool is_important
    int created_by FK
  }
  audit_logs {
    bigint id PK
    int user_id "FK なし (記録を残すため)"
    varchar user_name "記録時点の氏名"
    varchar action
    varchar target_type
    int target_id
    varchar summary
    varchar ip_address
    datetime created_at
  }
```

## 補足

- `leave_grant_rules`・`holidays`・`settings`・`audit_logs` は他のテーブルと外部キーでつながっていません (`audit_logs.user_id` は社員を指しますが、記録を残すため外部キーにしていません)。
- 有給の残日数は保存せず、`leave_grants` の `days − used_days` (有効期限内のもの) から毎回計算します。
- `attendance_corrections.pending_key` は `status = 'pending'` のときだけ値が入る生成列です。一意制約により、同じ社員・同じ日の申請中の修正は 1 件までになります。
