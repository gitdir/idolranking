ALTER TABLE fan_posts
    ADD COLUMN badge_language_code VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NULL
    COMMENT 'Display-only language badge for newly imported dummy-authored posts' AFTER language_code;
