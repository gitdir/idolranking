UPDATE fan_garden_items
SET category_code = CASE category_code
    WHEN 'pots' THEN 'accessories'
    WHEN 'fences' THEN 'buildings'
    WHEN 'trees' THEN 'plants'
    WHEN 'paths' THEN 'others'
    WHEN 'decorations' THEN 'accessories'
    WHEN 'seasonal' THEN 'others'
    WHEN 'background' THEN 'backgrounds'
    ELSE 'others'
END
WHERE item_type IN ('placeable', 'background')
  AND category_code NOT IN ('furniture', 'accessories', 'buildings', 'animals', 'plants', 'backgrounds', 'effects', 'others');
