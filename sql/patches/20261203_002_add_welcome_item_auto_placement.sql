ALTER TABLE fan_garden_items
    ADD COLUMN welcome_auto_place TINYINT NOT NULL DEFAULT 0 AFTER welcome_enabled;

UPDATE fan_garden_items
SET welcome_auto_place = 1
WHERE welcome_enabled = 1 AND item_type = 'placeable' AND item_code LIKE 'welcome-%';
