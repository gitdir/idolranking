-- 기존 소유품과 배치를 변경하지 않고 신규 획득 및 배치 한도만 설정한다.
INSERT INTO site_settings (setting_key, setting_value, updated_by_member_idx, updated_at)
VALUES
    ('fan_garden_max_placed_items', '50', NULL, UTC_TIMESTAMP(6)),
    ('fan_garden_max_inventory_items', '100', NULL, UTC_TIMESTAMP(6));
