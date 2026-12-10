CREATE TABLE fan_garden_welcome_auto_placements (
    garden_idx BIGINT UNSIGNED NOT NULL,
    item_idx BIGINT UNSIGNED NOT NULL,
    inventory_idx BIGINT UNSIGNED NOT NULL,
    placed_at DATETIME(6) NOT NULL,
    PRIMARY KEY (garden_idx, item_idx),
    UNIQUE KEY uq_fg_welcome_auto_inventory (inventory_idx),
    CONSTRAINT fk_fg_welcome_auto_garden FOREIGN KEY (garden_idx) REFERENCES fan_gardens (idx),
    CONSTRAINT fk_fg_welcome_auto_item FOREIGN KEY (item_idx) REFERENCES fan_garden_items (idx),
    CONSTRAINT fk_fg_welcome_auto_inventory FOREIGN KEY (inventory_idx) REFERENCES fan_garden_inventory (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
