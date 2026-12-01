ALTER TABLE fan_garden_items
    ADD COLUMN appearance_weight INT UNSIGNED NOT NULL DEFAULT 100 COMMENT '꽃 상품 등장 가중치',
    ADD COLUMN product_name VARCHAR(200) NULL COMMENT '관리자가 지정한 꽃 상품명';

ALTER TABLE fan_garden_growth_images
    DROP PRIMARY KEY,
    ADD COLUMN idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '고유 ID' FIRST,
    ADD PRIMARY KEY (idx),
    ADD COLUMN item_idx BIGINT UNSIGNED NULL COMMENT '꽃 상품 또는 공통 씨앗 ID',
    ADD COLUMN display_width SMALLINT UNSIGNED NULL COMMENT '단계별 논리 너비',
    ADD COLUMN display_height SMALLINT UNSIGNED NULL COMMENT '단계별 논리 높이',
    ALTER COLUMN species_code SET DEFAULT 'product',
    ALTER COLUMN color_code SET DEFAULT 'product',
    ADD UNIQUE KEY uq_fg_growth_item_stage (item_idx, growth_stage),
    ADD CONSTRAINT fk_fg_growth_item FOREIGN KEY (item_idx) REFERENCES fan_garden_items (idx);

UPDATE fan_garden_growth_images AS growth
JOIN fan_garden_items AS seed ON seed.item_code = 'system-seed'
SET growth.item_idx = seed.idx
WHERE growth.growth_stage = 1;

-- 기존 종·색상 이미지를 상품별로 연결하고 원래 행은 보존한다.
INSERT INTO fan_garden_growth_images (growth_stage, item_idx, image_path, display_width, display_height)
SELECT growth.growth_stage, item.idx, growth.image_path, item.display_width, item.display_height
FROM fan_garden_growth_images AS growth
JOIN fan_garden_items AS item ON item.flower_species_code = growth.species_code
    AND item.flower_color_code = growth.color_code
WHERE item.item_type = 'flower' AND item.category_code = 'flowers'
    AND growth.growth_stage BETWEEN 2 AND 6 AND growth.item_idx IS NULL;
