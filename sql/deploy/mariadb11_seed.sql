-- Essential application configuration only. No member or activity data.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

INSERT INTO site_settings (setting_key, setting_value) VALUES
('fan_garden_hearts_per_degree', '100'),
('fan_garden_stage_1_degrees', '100'),
('fan_garden_stage_2_degrees', '150'),
('fan_garden_stage_3_degrees', '250'),
('fan_garden_stage_4_degrees', '400'),
('fan_garden_stage_5_degrees', '700'),
('fan_garden_stage_6_degrees', '1000'),
('fan_garden_stage_7_degrees', '1500'),
('fan_garden_max_placed_items', '50'),
('fan_garden_max_inventory_items', '100');

INSERT INTO heart_reward_settings (action_code, action_name, heart_amount, daily_limit, is_enabled) VALUES
('comment_create', '댓글 작성', 10, 20, 1),
('daily_attendance', '1~9일차 출석 보상', 10, 1, 1),
('attendance_mission_bonus', '10일차 지급 하트', 100, 0, 1),
('attendance_days_11_19', '11~19일차 출석 보상', 100, 0, 1),
('attendance_day_20', '20일차 지급 하트', 500, 0, 1),
('fan_post_create', '팬포스트 작성', 30, 20, 1),
('quiz_creator_reward_1', '퀴즈 제작자 보상 (1문항)', 3, 0, 1),
('quiz_creator_reward_2', '퀴즈 제작자 보상 (2문항)', 5, 0, 1),
('quiz_creator_reward_3', '퀴즈 제작자 보상 (3문항)', 10, 0, 1),
('quiz_weekly_rank_1', '주간 퀴즈 참여 순위 1위', 1000, 0, 1),
('quiz_weekly_rank_2', '주간 퀴즈 참여 순위 2위', 500, 0, 1),
('quiz_weekly_rank_3', '주간 퀴즈 참여 순위 3위', 100, 0, 1),
('fan_post_recommend_received', '팬포스트 추천 받음', 1, 100, 1),
('idol_registration_approved', '아이돌/그룹 등록 승인', 3000, 0, 1),
('invite_friend', '친구 초대 성공', 1000, 0, 1),
('profile_complete', '프로필 완성', 100, 0, 1),
('signup', '가입 완료', 1000, 0, 1),
('watch_ads', 'Watch Ads', 50, 10, 0);

INSERT INTO heart_reward_settings (action_code, action_name, heart_amount, daily_limit, is_enabled) VALUES
('weekly_vote_days', '주간 투표 미션', 100, 5, 1),
('weekly_likes', '주간 추천 미션', 100, 20, 1),
('weekly_mission_bonus', '주간 미션 완료 보너스', 100, 0, 1);

-- Attendance uses two inclusive ranges and two fixed milestone rewards.
UPDATE heart_reward_settings
SET min_heart_amount = heart_amount, max_heart_amount = 30
WHERE action_code = 'daily_attendance';

UPDATE heart_reward_settings
SET min_heart_amount = heart_amount, max_heart_amount = 300
WHERE action_code = 'attendance_days_11_19';

INSERT INTO heart_reward_settings (action_code, action_name, heart_amount, min_heart_amount, max_heart_amount, daily_limit, is_enabled)
SELECT 'quiz_perfect', 'Quiz Perfect Score', 20, 10, 30, 0, 1
WHERE NOT EXISTS (SELECT 1 FROM heart_reward_settings WHERE action_code = 'quiz_perfect');

INSERT INTO fan_garden_items
    (item_code, flower_species_code, flower_color_code, category_code, item_type, image_path, display_width, display_height,
     is_flippable, is_rotatable, is_removable, is_deletable, is_on_sale, heart_price, sort_order)
VALUES
    ('system-flower-cherry', 'cherry', 'pink', 'flowers', 'flower', 'fan-garden/flowers/legacy/cherry-blossom.webp', 68, 126, 1, 1, 0, 1, 0, 500, 10),
    ('system-flower-rose', 'rose', 'red', 'flowers', 'flower', 'fan-garden/flowers/legacy/rose.webp', 68, 126, 1, 1, 0, 1, 0, 500, 20),
    ('system-flower-hydrangea', 'hydrangea', 'blue', 'flowers', 'flower', 'fan-garden/flowers/legacy/hydrangea.webp', 68, 126, 1, 1, 0, 1, 0, 500, 30),
    ('system-flower-sunflower', 'sunflower', 'yellow', 'flowers', 'flower', 'fan-garden/flowers/legacy/sunflower.webp', 68, 126, 1, 1, 0, 1, 0, 700, 40),
    ('system-seed', NULL, NULL, 'flowers', 'seed', 'fan-garden/flowers/common/step1.webp', 22, 22, 0, 0, 0, 0, 0, 0, 50),
    ('system-pot', NULL, NULL, 'accessories', 'placeable', 'images/fan-garden/default-pot.webp', 68, 57, 1, 1, 1, 1, 0, 0, 60)
ON DUPLICATE KEY UPDATE idx = fan_garden_items.idx;

UPDATE fan_garden_items SET product_name = '기본 씨앗', appearance_weight = 100
WHERE item_code = 'system-seed';

INSERT INTO fan_garden_growth_images (growth_stage, species_code, color_code, image_path, item_idx)
SELECT 1, '', '', 'fan-garden/flowers/common/step1.webp', idx FROM fan_garden_items WHERE item_code = 'system-seed'
ON DUPLICATE KEY UPDATE growth_stage = fan_garden_growth_images.growth_stage;
