ALTER TABLE fan_garden_flowers
    ADD COLUMN seed_item_idx BIGINT UNSIGNED NULL COMMENT '심을 때 선택한 씨앗 상품 ID' AFTER item_idx,
    ADD CONSTRAINT fk_fg_flowers_seed_item FOREIGN KEY (seed_item_idx) REFERENCES fan_garden_items (idx);

ALTER TABLE fan_garden_items
    MODIFY COLUMN appearance_weight INT UNSIGNED NOT NULL DEFAULT 100 COMMENT '씨앗 또는 꽃 상품 선택 가중치';

UPDATE fan_garden_flowers AS flower
JOIN fan_garden_items AS seed ON seed.item_code = 'system-seed'
SET flower.seed_item_idx = seed.idx
WHERE flower.seed_item_idx IS NULL;

UPDATE fan_garden_items
SET item_type = 'seed', category_code = 'flowers',
    product_name = '기본 씨앗', appearance_weight = 100,
    image_path = 'fan-garden/flowers/common/step1.webp',
    display_width = 22, display_height = 22,
    is_active = 1, updated_at = UTC_TIMESTAMP(6)
WHERE item_code = 'system-seed';

CREATE TABLE fan_garden_seed_flower_weights (
    seed_item_idx BIGINT UNSIGNED NOT NULL COMMENT '씨앗 상품 ID',
    flower_item_idx BIGINT UNSIGNED NOT NULL COMMENT '꽃 상품 ID',
    multiplier DECIMAL(8,3) NOT NULL COMMENT '씨앗별 꽃 가중치 배수',
    PRIMARY KEY (seed_item_idx, flower_item_idx),
    KEY ix_fg_seed_flower_weight_flower (flower_item_idx),
    CONSTRAINT fk_fg_seed_flower_weight_seed FOREIGN KEY (seed_item_idx) REFERENCES fan_garden_items (idx),
    CONSTRAINT fk_fg_seed_flower_weight_flower FOREIGN KEY (flower_item_idx) REFERENCES fan_garden_items (idx),
    CONSTRAINT ck_fg_seed_flower_multiplier CHECK (multiplier >= 0 AND multiplier <> 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='기본값 1을 제외한 씨앗별 꽃 가중치 배수';
