ALTER TABLE fan_garden_items
    ADD COLUMN deleted_at DATETIME(6) NULL COMMENT '관리자 상품 삭제 시각' AFTER updated_at;
