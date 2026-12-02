ALTER TABLE fan_garden_items
    ADD COLUMN welcome_enabled TINYINT NOT NULL DEFAULT 0 AFTER is_active;

UPDATE fan_garden_items AS item
JOIN site_settings AS selected ON selected.setting_key = 'fan_garden_welcome_item_idx'
    AND selected.setting_value = CAST(item.idx AS CHAR)
JOIN site_settings AS enabled ON enabled.setting_key = 'fan_garden_welcome_enabled'
    AND enabled.setting_value = '1'
SET item.welcome_enabled = 1
WHERE item.item_type = 'placeable' AND item.item_code LIKE 'welcome-%';
