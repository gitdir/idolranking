-- Instagram Graph API settings and import history. Apply the matching forward patch to existing databases.
CREATE TABLE `instagram_settings` (
  `idx` tinyint unsigned NOT NULL,
  `graph_version` varchar(10) NOT NULL DEFAULT 'v27.0',
  `account_id` varchar(32) NOT NULL,
  `access_token_encrypted` mediumtext,
  `is_enabled` tinyint unsigned NOT NULL DEFAULT 0,
  `interval_minutes` int unsigned NOT NULL DEFAULT 5,
  `next_run_at` datetime(6) DEFAULT NULL COMMENT 'UTC',
  `last_idol_idx` bigint unsigned DEFAULT NULL,
  `last_success_at` datetime(6) DEFAULT NULL COMMENT 'UTC',
  `last_error` varchar(500) DEFAULT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`idx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `instagram_imports` (
  `idx` bigint unsigned NOT NULL AUTO_INCREMENT,
  `instagram_media_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `shortcode` varchar(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `idol_idx` bigint unsigned NOT NULL,
  `fan_post_idx` bigint unsigned DEFAULT NULL,
  `username` varchar(30) NOT NULL,
  `media_type` varchar(24) NOT NULL,
  `permalink` varchar(2048) NOT NULL,
  `source_published_at` datetime(6) NOT NULL COMMENT 'UTC',
  `created_at` datetime(6) NOT NULL,
  PRIMARY KEY (`idx`),
  UNIQUE KEY `uq_instagram_imports_media_id` (`instagram_media_id`),
  UNIQUE KEY `uq_instagram_imports_shortcode` (`shortcode`),
  KEY `idx_instagram_imports_idol_created` (`idol_idx`,`created_at`),
  KEY `idx_instagram_imports_fan_post_idx` (`fan_post_idx`),
  CONSTRAINT `fk_instagram_imports_idol_idx` FOREIGN KEY (`idol_idx`) REFERENCES `idols` (`idx`),
  CONSTRAINT `fk_instagram_imports_fan_post_idx` FOREIGN KEY (`fan_post_idx`) REFERENCES `fan_posts` (`idx`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
