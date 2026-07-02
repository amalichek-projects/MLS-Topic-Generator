-- MLSForums Topic Generator v3.5.9 News Diagnostics + RSS Improvements
-- Safe to run more than once on MySQL 8+ if your client supports IF NOT EXISTS for ADD COLUMN.

ALTER TABLE settings ADD COLUMN IF NOT EXISTS news_last_debug TEXT NULL;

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
