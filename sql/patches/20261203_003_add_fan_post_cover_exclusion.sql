ALTER TABLE fan_posts
    ADD COLUMN is_cover_excluded TINYINT(1) NOT NULL DEFAULT 0 COMMENT '대표 이미지 후보 제외 여부 (0: 포함, 1: 제외)' AFTER image_path;
