-- 기존 출석과 지급 이력은 유지하고, 새 출석부터 미션 일차를 기록한다.
ALTER TABLE daily_check_ins
    ADD COLUMN mission_day TINYINT UNSIGNED NULL AFTER check_in_date;

UPDATE heart_reward_settings
SET heart_amount = 30, min_heart_amount = NULL, max_heart_amount = NULL, daily_limit = 1
WHERE action_code = 'daily_attendance';

INSERT INTO heart_reward_settings (action_code, action_name, heart_amount, daily_limit, is_enabled)
VALUES ('attendance_mission_bonus', '10일 연속 출석 보너스', 100, 0, 1)
ON DUPLICATE KEY UPDATE action_code = action_code;
