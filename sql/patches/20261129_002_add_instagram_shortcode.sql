ALTER TABLE `instagram_imports`
  ADD COLUMN `shortcode` varchar(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL AFTER `instagram_media_id`,
  ADD UNIQUE KEY `uq_instagram_imports_shortcode` (`shortcode`);
