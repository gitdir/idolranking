ALTER TABLE fan_posts
    ADD COLUMN language_is_auto TINYINT UNSIGNED NOT NULL DEFAULT 0
        COMMENT '1 when the post language is automatically detected from content'
        AFTER language_code;

-- Existing imported posts have no explicit member-selected language.
UPDATE fan_posts AS p
JOIN instagram_imports AS i ON i.fan_post_idx = p.idx
SET p.language_is_auto = 1;

UPDATE fan_posts AS p
JOIN scrape_imports AS i ON i.fan_post_idx = p.idx AND i.status = 'imported'
SET p.language_is_auto = 1;
