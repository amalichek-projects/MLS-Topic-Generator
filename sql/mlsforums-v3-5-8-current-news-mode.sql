-- MLSForums Topic Generator v3.5.8 Current News Mode
-- Safe to run more than once on MySQL 8+ if your client supports IF NOT EXISTS for ADD COLUMN.

ALTER TABLE settings ADD COLUMN IF NOT EXISTS enable_current_news_topics TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS current_news_chance INT NOT NULL DEFAULT 70;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_lookback_hours INT NOT NULL DEFAULT 48;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_min_score INT NOT NULL DEFAULT 5;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_sources TEXT NULL;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_embed_images TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_embed_videos TINYINT(1) NOT NULL DEFAULT 1;

CREATE TABLE IF NOT EXISTS news_topic_sources (
  id INT AUTO_INCREMENT PRIMARY KEY,
  source_url_hash CHAR(40) NOT NULL UNIQUE,
  source_url VARCHAR(700) NOT NULL,
  source_name VARCHAR(190) NULL,
  headline VARCHAR(500) NOT NULL,
  published_at DATETIME NULL,
  image_url VARCHAR(700) NULL,
  video_url VARCHAR(700) NULL,
  score INT NOT NULL DEFAULT 0,
  draft_id INT NULL,
  remote_topic_id VARCHAR(80) NULL,
  status ENUM('detected','draft','approval_queue','posted','skipped','failed') DEFAULT 'detected',
  error_message TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
