-- MLSForums Topic Generator V3.2 update
-- Ports applicable AliensAndSpace V2.6.4 enhancements into the MLSForums generator.
-- Run after the V3.1 sports-content-engine migration if upgrading an existing install.

ALTER TABLE settings
  ADD COLUMN enable_opener_variations TINYINT(1) NOT NULL DEFAULT 1 AFTER enable_video_suggestions,
  ADD COLUMN opener_variations TEXT NULL AFTER enable_opener_variations,
  ADD COLUMN generate_followup_replies TINYINT(1) NOT NULL DEFAULT 0 AFTER opener_variations,
  ADD COLUMN replies_per_topic INT NOT NULL DEFAULT 0 AFTER generate_followup_replies,
  ADD COLUMN reply_probability INT NOT NULL DEFAULT 35 AFTER replies_per_topic,
  ADD COLUMN reply_delay_min_hours INT NOT NULL DEFAULT 8 AFTER reply_probability,
  ADD COLUMN reply_delay_max_hours INT NOT NULL DEFAULT 36 AFTER reply_delay_min_hours,
  ADD COLUMN replies_per_cron_run INT NOT NULL DEFAULT 1 AFTER reply_delay_max_hours,
  ADD COLUMN enable_length_variation TINYINT(1) NOT NULL DEFAULT 0 AFTER replies_per_cron_run,
  ADD COLUMN short_topic_chance INT NOT NULL DEFAULT 35 AFTER enable_length_variation,
  ADD COLUMN short_topic_words INT NOT NULL DEFAULT 375 AFTER short_topic_chance;

ALTER TABLE cron_runs
  ADD COLUMN replies_posted INT NOT NULL DEFAULT 0 AFTER topics_posted;

CREATE TABLE IF NOT EXISTS topic_replies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  draft_id INT NOT NULL,
  remote_topic_id VARCHAR(80) NOT NULL,
  remote_post_id VARCHAR(80) NULL,
  forum_id INT NULL,
  topic_author_member_id INT NULL,
  reply_number INT NOT NULL DEFAULT 1,
  author_member_id INT NULL,
  author_persona VARCHAR(255) NULL,
  body MEDIUMTEXT NULL,
  status ENUM('queued','created','failed','approval_queue','posted','skipped') DEFAULT 'queued',
  error_message TEXT NULL,
  eligible_after DATETIME NULL,
  posted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
