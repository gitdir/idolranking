ALTER TABLE member_access_logs
    ADD COLUMN country_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NULL
        COMMENT 'ISO 3166-1 alpha-2 country resolved from visitor IP at access time; unknown is NULL'
        AFTER ip_address,
    ADD KEY idx_member_access_country_created_at_idx (country_code, created_at, idx);
