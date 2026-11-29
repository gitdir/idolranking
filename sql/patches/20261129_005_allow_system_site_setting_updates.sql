-- Automated settings updates have no member actor. Keep the existing type, index, and foreign key.
ALTER TABLE site_settings
    MODIFY COLUMN updated_by_member_idx BIGINT UNSIGNED NULL DEFAULT NULL;
