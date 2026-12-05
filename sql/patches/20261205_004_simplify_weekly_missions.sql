SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

DELETE FROM heart_reward_settings
WHERE action_code IN ('weekly_fan_posts', 'weekly_comments');

UPDATE heart_reward_settings
SET heart_amount = 100,
    daily_limit = CASE action_code
        WHEN 'weekly_vote_days' THEN 5
        WHEN 'weekly_likes' THEN 20
        ELSE 0
    END,
    is_enabled = 1
WHERE action_code IN ('weekly_vote_days', 'weekly_likes', 'weekly_mission_bonus');
