-- MLSForums Topic Generator v3.5.3 - World Cup Highlight Engine
-- Run once after uploading v3.5.3.

ALTER TABLE settings
  ADD COLUMN enable_youtube_highlight_topics TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN youtube_highlight_lookback_hours INT NOT NULL DEFAULT 72,
  ADD COLUMN youtube_highlights_max_per_run INT NOT NULL DEFAULT 25;

CREATE TABLE IF NOT EXISTS youtube_highlight_topics (
  id INT AUTO_INCREMENT PRIMARY KEY,
  video_id VARCHAR(40) NOT NULL UNIQUE,
  channel_name VARCHAR(120) NULL,
  channel_handle VARCHAR(120) NULL,
  video_title VARCHAR(255) NOT NULL,
  video_url VARCHAR(500) NOT NULL,
  published_at DATETIME NULL,
  draft_id INT NULL,
  remote_topic_id VARCHAR(80) NULL,
  status ENUM('detected','draft','approval_queue','posted','skipped','failed') DEFAULT 'detected',
  error_message TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- If your MySQL version does not allow the multi-column ALTER above because a
-- column already exists, skip the ALTER and let cron auto-create the table.
