ALTER TABLE fan_garden_placements
    ADD COLUMN scale DECIMAL(4,3) NOT NULL DEFAULT 1.000 AFTER rotation_angle;
