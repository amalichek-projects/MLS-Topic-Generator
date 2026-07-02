-- MLSForums Topic Generator v3.6 Player News Engine
-- Optional manual migration. The app also auto-adds these columns from NewsCollector::ensureTablesAndSettings().

ALTER TABLE settings ADD COLUMN IF NOT EXISTS enable_featured_player_news TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS featured_player_news_list TEXT NULL;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_skip_low_value TINYINT(1) NOT NULL DEFAULT 1;
