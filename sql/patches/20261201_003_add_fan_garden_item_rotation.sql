ALTER TABLE fan_garden_items
    ADD COLUMN is_rotatable TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '90도 단위 시계 방향 회전 허용 여부' AFTER display_height;

ALTER TABLE fan_garden_placements
    ADD COLUMN rotation_angle SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '시계 방향 회전 각도 (0, 90, 180, 270)' AFTER flip_x;
