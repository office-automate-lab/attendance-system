-- =========================================================
-- 勤怠・休暇管理システム  データベース定義 (MySQL 8.0 / utf8mb4)
-- CREATE TABLE IF NOT EXISTS なので、何度実行しても既存データは消えない。
-- 初期データ (休暇種別・付与ルール・設定・祝日) は initial-data.sql。
-- =========================================================

-- 部署
CREATE TABLE IF NOT EXISTS departments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_departments_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 社員 (ログインユーザー)
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_code VARCHAR(20) NOT NULL COMMENT '社員番号',
  name VARCHAR(50) NOT NULL,
  name_kana VARCHAR(50) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('employee', 'approver', 'admin') NOT NULL DEFAULT 'employee',
  department_id INT UNSIGNED NULL,
  hire_date DATE NOT NULL COMMENT '入社日 (有給の付与基準)',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  failed_login_count INT NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  last_login_at DATETIME NULL,
  session_version INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'パスワード変更・無効化で加算し、他端末のセッションを無効にする',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_code (employee_code),
  KEY idx_users_department (department_id),
  CONSTRAINT fk_users_department FOREIGN KEY (department_id) REFERENCES departments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 勤怠 (1 人 1 日 1 行。打刻と承認済みの修正で更新し、計算結果も保存する)
CREATE TABLE IF NOT EXISTS attendance_records (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  work_date DATE NOT NULL COMMENT '勤務日 (出勤した日)',
  clock_in DATETIME NULL,
  clock_out DATETIME NULL,
  break_minutes INT NOT NULL DEFAULT 0 COMMENT '記録した休憩の合計 (分)',
  break_started_at DATETIME NULL COMMENT '休憩中なら開始時刻',
  work_minutes INT NOT NULL DEFAULT 0 COMMENT '実働 (分)',
  overtime_minutes INT NOT NULL DEFAULT 0 COMMENT '残業 = 平日の所定超え (分)',
  holiday_work_minutes INT NOT NULL DEFAULT 0 COMMENT '休日労働 (分)',
  applied_break_minutes INT NOT NULL DEFAULT 0 COMMENT '計算に使った休憩 (自動控除を含む)',
  source ENUM('punch', 'correction') NOT NULL DEFAULT 'punch',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_attendance_user_date (user_id, work_date),
  KEY idx_attendance_date (work_date),
  CONSTRAINT fk_attendance_user FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT chk_attendance_minutes CHECK (break_minutes >= 0 AND work_minutes >= 0 AND overtime_minutes >= 0 AND holiday_work_minutes >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 勤怠修正申請
CREATE TABLE IF NOT EXISTS attendance_corrections (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  work_date DATE NOT NULL,
  clock_in DATETIME NOT NULL,
  clock_out DATETIME NOT NULL,
  break_minutes INT NOT NULL,
  before_clock_in DATETIME NULL COMMENT '申請時点の打刻 (比較表示用)',
  before_clock_out DATETIME NULL,
  before_break_minutes INT NULL,
  reason VARCHAR(500) NOT NULL,
  status ENUM('pending', 'approved', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending',
  approver_id INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  decision_comment VARCHAR(500) NOT NULL DEFAULT '',
  -- 申請中の修正は 1 人 1 日 1 件まで (申請中以外は NULL なので何件でも可)
  pending_key BIGINT UNSIGNED GENERATED ALWAYS AS (
    IF(status = 'pending', user_id * 100000000 + YEAR(work_date) * 10000 + MONTH(work_date) * 100 + DAY(work_date), NULL)
  ) STORED,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_corrections_pending (pending_key),
  KEY idx_corrections_user (user_id, work_date),
  KEY idx_corrections_status (status, created_at),
  CONSTRAINT fk_corrections_user FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT fk_corrections_approver FOREIGN KEY (approver_id) REFERENCES users (id),
  CONSTRAINT chk_corrections_time CHECK (clock_out > clock_in AND break_minutes >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 休暇種別 (paid = 年次有給 (残日数を使う) / special = 特別休暇 / absence = 欠勤)
CREATE TABLE IF NOT EXISTS leave_types (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NULL COMMENT 'システムが使う種別の識別子 (paid_leave / absence)。管理者が追加した種別は NULL',
  name VARCHAR(30) NOT NULL,
  category ENUM('paid', 'special', 'absence') NOT NULL,
  is_paid TINYINT(1) NOT NULL DEFAULT 1 COMMENT '給与上の扱い (表示用)',
  allow_half_day TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_leave_types_name (name),
  UNIQUE KEY uq_leave_types_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 休暇申請
CREATE TABLE IF NOT EXISTS leave_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  leave_type_id INT UNSIGNED NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  unit ENUM('full', 'am', 'pm') NOT NULL DEFAULT 'full' COMMENT '全日 / 午前半休 / 午後半休',
  days DECIMAL(5,1) NOT NULL COMMENT '営業日だけを数えた日数 (半休は 0.5)',
  reason VARCHAR(500) NOT NULL DEFAULT '',
  status ENUM('pending', 'approved', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending',
  approver_id INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  decision_comment VARCHAR(500) NOT NULL DEFAULT '',
  cancelled_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_leave_requests_user (user_id, start_date),
  KEY idx_leave_requests_period (start_date, end_date),
  KEY idx_leave_requests_status (status, created_at),
  CONSTRAINT fk_leave_requests_user FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT fk_leave_requests_type FOREIGN KEY (leave_type_id) REFERENCES leave_types (id),
  CONSTRAINT fk_leave_requests_approver FOREIGN KEY (approver_id) REFERENCES users (id),
  CONSTRAINT chk_leave_requests_period CHECK (end_date >= start_date AND days > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 有給休暇の付与ルール (勤続月数に達したら付与する日数)
CREATE TABLE IF NOT EXISTS leave_grant_rules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  service_months INT NOT NULL,
  days DECIMAL(4,1) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_grant_rules_months (service_months),
  CONSTRAINT chk_grant_rules CHECK (service_months >= 0 AND days > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 有給休暇の付与 (1 回の付与 = 1 行。used_days は承認済み申請で消化した日数)
CREATE TABLE IF NOT EXISTS leave_grants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  grant_date DATE NOT NULL,
  expires_on DATE NOT NULL COMMENT 'この日まで使える',
  days DECIMAL(5,1) NOT NULL,
  used_days DECIMAL(5,1) NOT NULL DEFAULT 0,
  kind ENUM('auto', 'manual') NOT NULL,
  service_months INT NULL COMMENT '自動付与の段階 (同じ段階を二重に付与しないため)',
  note VARCHAR(200) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_grants_auto (user_id, kind, service_months),
  KEY idx_grants_user (user_id, expires_on),
  CONSTRAINT fk_grants_user FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT fk_grants_created_by FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT chk_grants_days CHECK (days > 0 AND used_days >= 0 AND used_days <= days AND expires_on >= grant_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- どの申請がどの付与から何日使ったか (取消・期限切れの計算を正確にするため)
CREATE TABLE IF NOT EXISTS leave_usages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  leave_request_id INT UNSIGNED NOT NULL,
  leave_grant_id INT UNSIGNED NOT NULL,
  days DECIMAL(5,1) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_usages (leave_request_id, leave_grant_id),
  KEY idx_usages_grant (leave_grant_id),
  CONSTRAINT fk_usages_request FOREIGN KEY (leave_request_id) REFERENCES leave_requests (id),
  CONSTRAINT fk_usages_grant FOREIGN KEY (leave_grant_id) REFERENCES leave_grants (id),
  CONSTRAINT chk_usages_days CHECK (days > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 祝日・会社休日 (定休曜日は settings の weekly_holidays)
CREATE TABLE IF NOT EXISTS holidays (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  holiday_date DATE NOT NULL,
  name VARCHAR(50) NOT NULL,
  kind ENUM('national', 'company') NOT NULL DEFAULT 'national',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_holidays_date (holiday_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- システム設定 (キーと値)
CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(50) NOT NULL PRIMARY KEY,
  setting_value VARCHAR(500) NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- お知らせ
CREATE TABLE IF NOT EXISTS announcements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  body TEXT NOT NULL,
  publish_from DATE NOT NULL,
  publish_until DATE NULL,
  is_important TINYINT(1) NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_announcements_period (publish_from, publish_until),
  CONSTRAINT fk_announcements_user FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 監査ログ (操作者の名前は記録時点の値を残す)
CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  user_name VARCHAR(50) NOT NULL DEFAULT '',
  action VARCHAR(50) NOT NULL,
  target_type VARCHAR(30) NOT NULL DEFAULT '',
  target_id INT UNSIGNED NULL,
  summary VARCHAR(255) NOT NULL DEFAULT '',
  ip_address VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_created (created_at),
  KEY idx_audit_user (user_id, created_at),
  KEY idx_audit_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
