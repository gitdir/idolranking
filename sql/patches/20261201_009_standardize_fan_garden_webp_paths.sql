-- Publish the verified WebP files alongside the originals before applying.
START TRANSACTION;

UPDATE fan_garden_items
SET image_path = CONCAT(LEFT(image_path, CHAR_LENGTH(image_path) - 4), '.webp')
WHERE image_path IN (
    'fan-garden/flowers/legacy/cherry-blossom.svg',
    'fan-garden/flowers/legacy/rose.svg',
    'fan-garden/flowers/legacy/hydrangea.svg',
    'fan-garden/flowers/legacy/sunflower.svg',
    'images/fan-garden/seeds.png',
    'images/fan-garden/default-pot.svg'
);

UPDATE fan_garden_growth_images
SET image_path = 'fan-garden/flowers/common/step1.webp'
WHERE growth_stage = 1 AND species_code = '' AND color_code = ''
  AND image_path = 'fan-garden/flowers/common/step1.png';

COMMIT;
