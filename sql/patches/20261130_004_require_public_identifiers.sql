-- Run only after public-ids:backfill reports zero NULL identifiers.
ALTER TABLE idols
    MODIFY COLUMN slug VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL;

ALTER TABLE fan_posts
    MODIFY COLUMN fan_post_code VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL;
