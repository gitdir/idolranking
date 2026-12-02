ALTER TABLE fan_garden_items
    ADD COLUMN is_admin_only TINYINT NOT NULL DEFAULT 0 COMMENT '실제 로그인 관리자 전용 상품 여부' AFTER is_active;
