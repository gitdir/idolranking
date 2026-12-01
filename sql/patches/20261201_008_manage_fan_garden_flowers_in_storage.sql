ALTER TABLE fan_garden_items
    ADD COLUMN flower_species_code VARCHAR(32) NULL COMMENT '꽃 아이템의 종 코드' AFTER item_code,
    ADD COLUMN flower_color_code VARCHAR(32) NULL COMMENT '꽃 아이템의 색상 코드' AFTER flower_species_code;

UPDATE fan_garden_items
SET flower_species_code = CASE item_code
        WHEN 'system-flower-cherry' THEN 'cherry'
        WHEN 'system-flower-rose' THEN 'rose'
        WHEN 'system-flower-hydrangea' THEN 'hydrangea'
        WHEN 'system-flower-sunflower' THEN 'sunflower'
    END,
    flower_color_code = CASE item_code
        WHEN 'system-flower-cherry' THEN 'pink'
        WHEN 'system-flower-rose' THEN 'red'
        WHEN 'system-flower-hydrangea' THEN 'blue'
        WHEN 'system-flower-sunflower' THEN 'yellow'
    END,
    image_path = CASE image_path
        WHEN 'images/fan-garden/cherry-blossom.svg' THEN 'fan-garden/flowers/legacy/cherry-blossom.svg'
        WHEN 'images/fan-garden/rose.svg' THEN 'fan-garden/flowers/legacy/rose.svg'
        WHEN 'images/fan-garden/hydrangea.svg' THEN 'fan-garden/flowers/legacy/hydrangea.svg'
        WHEN 'images/fan-garden/sunflower.svg' THEN 'fan-garden/flowers/legacy/sunflower.svg'
        ELSE image_path
    END
WHERE item_type = 'flower'
  AND item_code IN ('system-flower-cherry', 'system-flower-rose', 'system-flower-hydrangea', 'system-flower-sunflower');

UPDATE fan_garden_growth_images
SET image_path = 'fan-garden/flowers/common/step1.png'
WHERE growth_stage = 1
  AND species_code = ''
  AND color_code = ''
  AND image_path = 'assets/fan-garden/flowers/common/step1.png';
