-- 기존 투표·꽃 데이터는 변경하지 않고 현재 성장 기준을 설정으로 옮긴다.
INSERT INTO site_settings (setting_key, setting_value, updated_by_member_idx, updated_at) VALUES
('fan_garden_hearts_per_degree', '100', NULL, UTC_TIMESTAMP(6)),
('fan_garden_stage_1_degrees', '100', NULL, UTC_TIMESTAMP(6)),
('fan_garden_stage_2_degrees', '150', NULL, UTC_TIMESTAMP(6)),
('fan_garden_stage_3_degrees', '250', NULL, UTC_TIMESTAMP(6)),
('fan_garden_stage_4_degrees', '400', NULL, UTC_TIMESTAMP(6)),
('fan_garden_stage_5_degrees', '700', NULL, UTC_TIMESTAMP(6)),
('fan_garden_stage_6_degrees', '1000', NULL, UTC_TIMESTAMP(6));
