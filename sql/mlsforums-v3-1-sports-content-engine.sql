-- MLSForums Topic Generator V3.1 update
-- Adds current sports-content-engine settings for MLS match topics, World Cup topics,
-- highlight topic seeds, optional TheSportsDB integration, and reply generation support.

ALTER TABLE settings
  ADD COLUMN sportsdb_api_key VARCHAR(190) NULL AFTER enable_video_suggestions,
  ADD COLUMN sportsdb_mls_league_id VARCHAR(40) NULL AFTER sportsdb_api_key,
  ADD COLUMN sportsdb_worldcup_league_id VARCHAR(40) NULL AFTER sportsdb_mls_league_id,
  ADD COLUMN enable_sportsdb_topics TINYINT(1) NOT NULL DEFAULT 0 AFTER sportsdb_worldcup_league_id,
  ADD COLUMN enable_highlight_topics TINYINT(1) NOT NULL DEFAULT 1 AFTER enable_sportsdb_topics,
  ADD COLUMN enable_worldcup_topics TINYINT(1) NOT NULL DEFAULT 1 AFTER enable_highlight_topics,
  ADD COLUMN enable_mls_match_topics TINYINT(1) NOT NULL DEFAULT 1 AFTER enable_worldcup_topics,
  ADD COLUMN enable_reply_generation TINYINT(1) NOT NULL DEFAULT 0 AFTER enable_mls_match_topics;
