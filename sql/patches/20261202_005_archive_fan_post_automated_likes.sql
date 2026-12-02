-- Apply after switching to the shared writer, only where patch 004 was applied.
-- Preserve historical private records in place without publishing or deleting them.
RENAME TABLE fan_post_automated_likes TO fan_post_automated_likes_archive;
