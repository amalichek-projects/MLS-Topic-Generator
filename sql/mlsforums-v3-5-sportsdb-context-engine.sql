-- MLSForums Topic Generator V3.5 SportsDB Context Engine
-- Adds settings for TheSportsDB V2 live scores, highlights, V2 schedule, event details, and cache control.

ALTER TABLE settings
  ADD COLUMN IF NOT EXISTS sportsdb_enable_live_scores TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS sportsdb_enable_highlights TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS sportsdb_use_event_details TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS sportsdb_use_v2_schedule TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS sportsdb_cache_minutes INT NOT NULL DEFAULT 10;

-- Optional convenience defaults for MLSForums. Change IDs in Settings if TheSportsDB uses different league IDs.
UPDATE settings
SET sportsdb_api_key = CASE WHEN sportsdb_api_key IS NULL OR sportsdb_api_key = '' THEN '8959712763' ELSE sportsdb_api_key END,
    sportsdb_mls_league_id = CASE WHEN sportsdb_mls_league_id IS NULL OR sportsdb_mls_league_id = '' THEN '4346' ELSE sportsdb_mls_league_id END,
    enable_sportsdb_topics = 1,
    sportsdb_enable_live_scores = 1,
    sportsdb_enable_highlights = 1,
    sportsdb_use_v2_schedule = 1,
    sportsdb_cache_minutes = CASE WHEN sportsdb_cache_minutes IS NULL OR sportsdb_cache_minutes < 2 THEN 10 ELSE sportsdb_cache_minutes END
WHERE id = 1;
