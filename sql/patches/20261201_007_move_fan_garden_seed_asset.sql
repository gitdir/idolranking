UPDATE fan_garden_growth_images
SET image_path = 'assets/fan-garden/flowers/common/step1.png'
WHERE growth_stage = 1
  AND species_code = ''
  AND color_code = ''
  AND image_path = 'images/fan-garden/step1.png';
