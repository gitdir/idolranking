-- Keep scheduled dummy activity separate from genuine recommendations.
CREATE TABLE fan_post_automated_likes (
    fan_post_idx BIGINT UNSIGNED NOT NULL,
    member_idx BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (fan_post_idx, member_idx),
    KEY idx_automated_likes_member_idx (member_idx),
    CONSTRAINT fk_automated_likes_fan_post_idx FOREIGN KEY (fan_post_idx) REFERENCES fan_posts (idx) ON DELETE CASCADE,
    CONSTRAINT fk_automated_likes_member_idx FOREIGN KEY (member_idx) REFERENCES members (idx) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Scheduled likes excluded from public engagement and rewards';
