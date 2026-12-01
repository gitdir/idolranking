-- 꽃은 화분 없이 독립적으로 배치한다. 꽃과 화분 소유품 및 기존 독립 배치는 유지한다.
SET @fg_ddl = IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fan_garden_flowers' AND COLUMN_NAME = 'pot_inventory_idx'
), 'ALTER TABLE fan_garden_flowers DROP FOREIGN KEY fk_fg_flowers_5, DROP INDEX uq_fg_flower_pot, DROP COLUMN pot_inventory_idx', 'DO 0');
PREPARE fg_stmt FROM @fg_ddl;
EXECUTE fg_stmt;
DEALLOCATE PREPARE fg_stmt;
