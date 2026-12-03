ALTER TABLE fan_garden_growth_images
    DROP CONSTRAINT ck_fg_growth_image_variant,
    ADD CONSTRAINT ck_fg_growth_image_stage_variant CHECK (
        (growth_stage = 1 AND species_code = '' AND color_code = '')
        OR (growth_stage BETWEEN 2 AND 7 AND species_code <> '' AND color_code <> '')
    );

INSERT INTO site_settings (setting_key, setting_value, updated_by_member_idx, updated_at)
VALUES ('fan_garden_stage_7_degrees', '1500', NULL, UTC_TIMESTAMP(6));
