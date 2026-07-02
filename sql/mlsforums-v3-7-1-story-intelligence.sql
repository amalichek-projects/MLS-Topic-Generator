-- MLSForums Topic Generator v3.7.1 Story Intelligence
-- Optional only. The app auto-adds this column on load.

ALTER TABLE news_topic_sources
  ADD COLUMN story_fingerprint VARCHAR(190) NULL;

CREATE INDEX idx_news_story_fingerprint ON news_topic_sources (story_fingerprint);
