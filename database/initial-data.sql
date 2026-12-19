-- =========================================================
-- 初期データ (マスタ)。INSERT IGNORE なので、何度実行しても既存の値は変わらない。
-- 管理画面で変更した値も上書きしない。
-- =========================================================

-- 休暇種別
INSERT IGNORE INTO leave_types (code, name, category, is_paid, allow_half_day, sort_order) VALUES
  ('paid_leave', '年次有給休暇', 'paid', 1, 1, 10),
  (NULL, '慶弔休暇', 'special', 1, 0, 20),
  (NULL, '夏季休暇', 'special', 1, 0, 30),
  (NULL, '特別休暇 (その他)', 'special', 1, 1, 40),
  ('absence', '欠勤', 'absence', 0, 1, 90);

-- 有給休暇の付与ルール (初期値は一般的な週 5 日勤務の付与日数。会社の規程に合わせて管理画面で変更する)
INSERT IGNORE INTO leave_grant_rules (service_months, days) VALUES
  (6, 10), (18, 11), (30, 12), (42, 14), (54, 16), (66, 18), (78, 20);

-- システム設定
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
  ('company_name', 'サンプル株式会社'),
  ('work_start', '09:00'),
  ('work_end', '18:00'),
  ('scheduled_work_minutes', '480'),
  ('day_change_hour', '5'),
  ('auto_break_enabled', '1'),
  ('auto_break_threshold_minutes', '360'),
  ('default_break_minutes', '60'),
  ('weekly_holidays', '0,6'),
  ('overtime_alert_minutes', '2700'),
  ('paid_leave_expiry_months', '24'),
  ('session_timeout_minutes', '120');

-- 祝日 (内閣府の公表に基づく。春分・秋分の日は前年 2 月の官報で確定するため、年ごとに確認すること)
INSERT IGNORE INTO holidays (holiday_date, name, kind) VALUES
  ('2026-01-01', '元日', 'national'),
  ('2026-01-12', '成人の日', 'national'),
  ('2026-02-11', '建国記念の日', 'national'),
  ('2026-02-23', '天皇誕生日', 'national'),
  ('2026-03-20', '春分の日', 'national'),
  ('2026-04-29', '昭和の日', 'national'),
  ('2026-05-03', '憲法記念日', 'national'),
  ('2026-05-04', 'みどりの日', 'national'),
  ('2026-05-05', 'こどもの日', 'national'),
  ('2026-05-06', '休日 (振替休日)', 'national'),
  ('2026-07-20', '海の日', 'national'),
  ('2026-08-11', '山の日', 'national'),
  ('2026-09-21', '敬老の日', 'national'),
  ('2026-09-22', '休日 (国民の休日)', 'national'),
  ('2026-09-23', '秋分の日', 'national'),
  ('2026-10-12', 'スポーツの日', 'national'),
  ('2026-11-03', '文化の日', 'national'),
  ('2026-11-23', '勤労感謝の日', 'national'),
  ('2026-12-29', '年末年始休暇', 'company'),
  ('2026-12-30', '年末年始休暇', 'company'),
  ('2026-12-31', '年末年始休暇', 'company'),
  ('2027-01-01', '元日', 'national'),
  ('2027-01-02', '年末年始休暇', 'company'),
  ('2027-01-03', '年末年始休暇', 'company'),
  ('2027-01-11', '成人の日', 'national'),
  ('2027-02-11', '建国記念の日', 'national'),
  ('2027-02-23', '天皇誕生日', 'national'),
  ('2027-03-21', '春分の日', 'national'),
  ('2027-03-22', '休日 (振替休日)', 'national'),
  ('2027-04-29', '昭和の日', 'national'),
  ('2027-05-03', '憲法記念日', 'national'),
  ('2027-05-04', 'みどりの日', 'national'),
  ('2027-05-05', 'こどもの日', 'national'),
  ('2027-07-19', '海の日', 'national'),
  ('2027-08-11', '山の日', 'national'),
  ('2027-09-20', '敬老の日', 'national'),
  ('2027-09-23', '秋分の日', 'national'),
  ('2027-10-11', 'スポーツの日', 'national'),
  ('2027-11-03', '文化の日', 'national'),
  ('2027-11-23', '勤労感謝の日', 'national');
