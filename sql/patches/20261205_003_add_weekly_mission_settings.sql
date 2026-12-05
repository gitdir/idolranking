SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

INSERT INTO heart_reward_settings (action_code, action_name, heart_amount, daily_limit, is_enabled) VALUES
('weekly_vote_days', '주간 투표 미션', 100, 5, 1),
('weekly_fan_posts', '주간 팬포스트 미션', 200, 5, 1),
('weekly_comments', '주간 댓글 미션', 100, 10, 1),
('weekly_likes', '주간 추천 미션', 100, 20, 1),
('weekly_mission_bonus', '주간 미션 완료 보너스', 300, 0, 1)
ON DUPLICATE KEY UPDATE action_code = action_code;
