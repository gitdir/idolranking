ALTER TABLE fan_posts
    MODIFY COLUMN language_code VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NULL
        COMMENT 'Original post language code; NULL for legacy posts without a recorded language';

ALTER TABLE fan_post_comments
    MODIFY COLUMN language_code VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NULL
        COMMENT '원문 댓글 언어 코드; 과거 또는 확인되지 않은 댓글은 NULL';
