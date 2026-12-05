UPDATE heart_reward_settings
SET action_name = '1~9일차 출석 보상', heart_amount = 10, min_heart_amount = 10, max_heart_amount = 30, daily_limit = 1
WHERE action_code = 'daily_attendance';

UPDATE heart_reward_settings
SET action_name = '10일차 지급 하트', heart_amount = 100, min_heart_amount = NULL, max_heart_amount = NULL, daily_limit = 0, is_enabled = 1
WHERE action_code = 'attendance_mission_bonus';

INSERT INTO heart_reward_settings (action_code, action_name, heart_amount, min_heart_amount, max_heart_amount, daily_limit, is_enabled)
VALUES
('attendance_days_11_19', '11~19일차 출석 보상', 100, 100, 300, 0, 1),
('attendance_day_20', '20일차 지급 하트', 500, NULL, NULL, 0, 1)
ON DUPLICATE KEY UPDATE action_code = action_code;
