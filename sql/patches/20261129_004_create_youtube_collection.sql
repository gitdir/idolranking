CREATE TABLE youtube_settings (
    idx TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    api_key_encrypted MEDIUMTEXT NULL,
    is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,
    interval_minutes INT UNSIGNED NOT NULL DEFAULT 5,
    next_run_at DATETIME(6) NULL COMMENT 'UTC',
    last_idol_idx BIGINT UNSIGNED NULL,
    last_success_at DATETIME(6) NULL COMMENT 'UTC',
    last_error VARCHAR(500) NULL,
    updated_at DATETIME(6) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO youtube_settings (idx, is_enabled, interval_minutes, updated_at)
VALUES (1, 0, 5, UTC_TIMESTAMP(6));

CREATE TABLE youtube_channels (
    idol_idx BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    source_url VARCHAR(2048) NOT NULL,
    channel_id VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    uploads_playlist_id VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    resolved_at DATETIME(6) NOT NULL COMMENT 'UTC',
    CONSTRAINT fk_youtube_channels_idol_idx FOREIGN KEY (idol_idx) REFERENCES idols (idx) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE youtube_imports (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    video_id CHAR(11) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    idol_idx BIGINT UNSIGNED NOT NULL,
    fan_post_idx BIGINT UNSIGNED NULL,
    channel_id VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    source_published_at DATETIME(6) NOT NULL COMMENT 'UTC',
    thumbnail_url VARCHAR(2048) NULL,
    thumbnail_metadata JSON NULL,
    created_at DATETIME(6) NOT NULL,
    UNIQUE KEY uq_youtube_imports_video_id (video_id),
    KEY idx_youtube_imports_idol_created (idol_idx, created_at),
    KEY idx_youtube_imports_fan_post_idx (fan_post_idx),
    CONSTRAINT fk_youtube_imports_idol_idx FOREIGN KEY (idol_idx) REFERENCES idols (idx),
    CONSTRAINT fk_youtube_imports_fan_post_idx FOREIGN KEY (fan_post_idx) REFERENCES fan_posts (idx) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE youtube_collection_histories (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    idol_idx BIGINT UNSIGNED NULL,
    status VARCHAR(16) NOT NULL,
    message VARCHAR(500) NOT NULL,
    video_id CHAR(11) CHARACTER SET ascii COLLATE ascii_bin NULL,
    fan_post_idx BIGINT UNSIGNED NULL,
    created_at DATETIME(6) NOT NULL COMMENT 'UTC',
    KEY idx_youtube_histories_created (created_at),
    CONSTRAINT fk_youtube_histories_idol_idx FOREIGN KEY (idol_idx) REFERENCES idols (idx) ON DELETE SET NULL,
    CONSTRAINT fk_youtube_histories_fan_post_idx FOREIGN KEY (fan_post_idx) REFERENCES fan_posts (idx) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
