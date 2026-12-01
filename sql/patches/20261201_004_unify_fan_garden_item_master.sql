-- 팬 가든 공통 아이템 정의와 편집 권한. 기존 배치와 꽃 속성을 보존한다.
SET @fg_initialize = NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fan_garden_items' AND COLUMN_NAME = 'is_flippable'
);

-- 기존 상품의 첫 설정에만 반영한다. 재실행 시 관리자가 변경한 값은 유지한다.
UPDATE fan_garden_items
SET is_rotatable = 1
WHERE @fg_initialize AND item_type = 'placeable';

SET @fg_ddl = IF(NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fan_garden_items' AND COLUMN_NAME = 'is_flippable'
),
    'ALTER TABLE fan_garden_items ADD COLUMN is_flippable TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT ''좌우 반전 허용 여부''', 'DO 0');
PREPARE fg_stmt FROM @fg_ddl;
EXECUTE fg_stmt;
DEALLOCATE PREPARE fg_stmt;

SET @fg_ddl = IF(NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fan_garden_items' AND COLUMN_NAME = 'is_removable'
),
    'ALTER TABLE fan_garden_items ADD COLUMN is_removable TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT ''배치 제거 허용 여부''', 'DO 0');
PREPARE fg_stmt FROM @fg_ddl;
EXECUTE fg_stmt;
DEALLOCATE PREPARE fg_stmt;

SET @fg_ddl = IF(NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fan_garden_items' AND COLUMN_NAME = 'is_deletable'
),
    'ALTER TABLE fan_garden_items ADD COLUMN is_deletable TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT ''영구 삭제 허용 여부''', 'DO 0');
PREPARE fg_stmt FROM @fg_ddl;
EXECUTE fg_stmt;
DEALLOCATE PREPARE fg_stmt;

SET @fg_ddl = IF(NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fan_garden_flowers' AND COLUMN_NAME = 'item_idx'
),
    'ALTER TABLE fan_garden_flowers ADD COLUMN item_idx BIGINT UNSIGNED NULL COMMENT ''꽃 아이템 마스터 ID'' AFTER idol_idx', 'DO 0');
PREPARE fg_stmt FROM @fg_ddl;
EXECUTE fg_stmt;
DEALLOCATE PREPARE fg_stmt;

INSERT INTO fan_garden_items
    (item_code, category_code, item_type, image_path, display_width, display_height,
     is_flippable, is_rotatable, is_removable, is_deletable, is_on_sale, heart_price, sort_order)
VALUES
    ('system-flower-cherry', 'flowers', 'flower', 'images/fan-garden/cherry-blossom.svg', 68, 126, 1, 1, 0, 1, 0, 500, 10),
    ('system-flower-rose', 'flowers', 'flower', 'images/fan-garden/rose.svg', 68, 126, 1, 1, 0, 1, 0, 500, 20),
    ('system-flower-hydrangea', 'flowers', 'flower', 'images/fan-garden/hydrangea.svg', 68, 126, 1, 1, 0, 1, 0, 500, 30),
    ('system-flower-sunflower', 'flowers', 'flower', 'images/fan-garden/sunflower.svg', 68, 126, 1, 1, 0, 1, 0, 700, 40),
    ('system-seed', 'flowers', 'consumable', 'images/fan-garden/seeds.png', 22, 22, 0, 0, 0, 0, 0, 0, 50),
    ('system-pot', 'pots', 'placeable', 'images/fan-garden/default-pot.svg', 68, 57, 1, 1, 1, 1, 0, 0, 60)
ON DUPLICATE KEY UPDATE idx = fan_garden_items.idx;

-- 기존에 별도 그림이 없던 종은 종과 색 기록을 유지하고 기존 기본 그림을 사용한다.
UPDATE fan_garden_flowers AS flower
JOIN fan_garden_items AS item ON item.item_code = CONCAT('system-flower-', CASE
    WHEN flower.species_code IN ('cherry', 'rose', 'hydrangea', 'sunflower') THEN flower.species_code
    ELSE 'cherry' END)
SET flower.item_idx = item.idx
WHERE flower.item_idx IS NULL;

SET @fg_ddl = IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fan_garden_flowers' AND COLUMN_NAME = 'item_idx' AND IS_NULLABLE = 'YES'
),
    'ALTER TABLE fan_garden_flowers MODIFY COLUMN item_idx BIGINT UNSIGNED NOT NULL COMMENT ''꽃 아이템 마스터 ID''', 'DO 0');
PREPARE fg_stmt FROM @fg_ddl;
EXECUTE fg_stmt;
DEALLOCATE PREPARE fg_stmt;

SET @fg_ddl = IF(NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'fan_garden_flowers' AND CONSTRAINT_NAME = 'fk_fg_flowers_item'
),
    'ALTER TABLE fan_garden_flowers ADD CONSTRAINT fk_fg_flowers_item FOREIGN KEY (item_idx) REFERENCES fan_garden_items (idx)', 'DO 0');
PREPARE fg_stmt FROM @fg_ddl;
EXECUTE fg_stmt;
DEALLOCATE PREPARE fg_stmt;
