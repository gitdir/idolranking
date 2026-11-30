-- Apply before running public-ids:backfill. Nullable UNIQUE keys protect concurrent writes.
ALTER TABLE idols
    ADD COLUMN slug VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER english_name,
    ADD UNIQUE KEY uq_idols_slug (slug);

ALTER TABLE fan_posts
    ADD COLUMN fan_post_code VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER idx,
    ADD UNIQUE KEY uq_fan_posts_code (fan_post_code);
