-- MLSForums Topic Generator v4.0 optional SQL
-- Not required: app auto-adds these columns.
ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_mix_mls_news INT NOT NULL DEFAULT 40;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_mix_worldcup_highlight INT NOT NULL DEFAULT 20;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_mix_player_news INT NOT NULL DEFAULT 15;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_mix_transfer_news INT NOT NULL DEFAULT 10;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_mix_club_discussion INT NOT NULL DEFAULT 10;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_mix_evergreen INT NOT NULL DEFAULT 5;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_source_priority TEXT NULL;
