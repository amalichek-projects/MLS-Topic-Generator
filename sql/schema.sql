CREATE TABLE admins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE settings (
  id TINYINT PRIMARY KEY DEFAULT 1,
  site_url VARCHAR(255) NOT NULL,
  api_key_enc TEXT NOT NULL,
  openai_key_enc TEXT NULL,
  author_member_id INT NULL,
  author_member_ids TEXT NULL,
  cron_key VARCHAR(128) NULL,
  cron_enabled TINYINT(1) NOT NULL DEFAULT 0,
  topics_per_run INT NOT NULL DEFAULT 1,
  word_count INT NOT NULL DEFAULT 700,
  topic_cooldown_days INT NOT NULL DEFAULT 90,
  enabled_forum_ids TEXT NULL,
  posting_mode ENUM('draft_only','post_approval','post_public','post_hidden') NOT NULL DEFAULT 'draft_only',
  generation_mode ENUM('template','openai') NOT NULL DEFAULT 'template',
  content_style ENUM('forum_discussion','research_post','news_discussion','theory_discussion') NOT NULL DEFAULT 'forum_discussion',
  duplicate_check_enabled TINYINT(1) NOT NULL DEFAULT 1,
  include_images TINYINT(1) NOT NULL DEFAULT 0,
  include_video_prompt TINYINT(1) NOT NULL DEFAULT 0,
  default_topic_seeds TEXT NULL,
  fallback_behavior ENUM('stop','template') NOT NULL DEFAULT 'stop',
  persona_influence ENUM('low','medium','high') NOT NULL DEFAULT 'low',
  enable_image_suggestions TINYINT(1) NOT NULL DEFAULT 1,
  enable_video_suggestions TINYINT(1) NOT NULL DEFAULT 1,
  enable_opener_variations TINYINT(1) NOT NULL DEFAULT 1,
  opener_variations TEXT NULL,
  generate_followup_replies TINYINT(1) NOT NULL DEFAULT 0,
  replies_per_topic INT NOT NULL DEFAULT 0,
  reply_probability INT NOT NULL DEFAULT 35,
  reply_delay_min_hours INT NOT NULL DEFAULT 8,
  reply_delay_max_hours INT NOT NULL DEFAULT 36,
  replies_per_cron_run INT NOT NULL DEFAULT 1,
  enable_length_variation TINYINT(1) NOT NULL DEFAULT 0,
  short_topic_chance INT NOT NULL DEFAULT 35,
  short_topic_words INT NOT NULL DEFAULT 375,
  sportsdb_api_key VARCHAR(190) NULL,
  sportsdb_mls_league_id VARCHAR(40) NULL,
  sportsdb_worldcup_league_id VARCHAR(40) NULL,
  enable_sportsdb_topics TINYINT(1) NOT NULL DEFAULT 0,
  enable_highlight_topics TINYINT(1) NOT NULL DEFAULT 1,
  enable_worldcup_topics TINYINT(1) NOT NULL DEFAULT 1,
  enable_mls_match_topics TINYINT(1) NOT NULL DEFAULT 1,
  enable_reply_generation TINYINT(1) NOT NULL DEFAULT 0,
  sportsdb_enable_live_scores TINYINT(1) NOT NULL DEFAULT 1,
  sportsdb_enable_highlights TINYINT(1) NOT NULL DEFAULT 1,
  sportsdb_use_event_details TINYINT(1) NOT NULL DEFAULT 0,
  sportsdb_use_v2_schedule TINYINT(1) NOT NULL DEFAULT 1,
  sportsdb_cache_minutes INT NOT NULL DEFAULT 10,
  enable_current_news_topics TINYINT(1) NOT NULL DEFAULT 1,
  current_news_chance INT NOT NULL DEFAULT 70,
  news_lookback_hours INT NOT NULL DEFAULT 48,
  news_min_score INT NOT NULL DEFAULT 5,
  news_sources TEXT NULL,
  news_embed_images TINYINT(1) NOT NULL DEFAULT 1,
  news_embed_videos TINYINT(1) NOT NULL DEFAULT 1,
  enable_youtube_highlight_topics TINYINT(1) NOT NULL DEFAULT 1,
  youtube_highlight_lookback_hours INT NOT NULL DEFAULT 72,
  youtube_highlights_max_per_run INT NOT NULL DEFAULT 25,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE topic_drafts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  forum_id INT NOT NULL,
  forum_name VARCHAR(255) NULL,
  seed_keyword VARCHAR(255) NULL,
  title VARCHAR(255) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  meta_description VARCHAR(255) NULL,
  tags VARCHAR(500) NULL,
  status ENUM('draft','posted','failed','approval_queue','hidden_posted','pending_invision','rejected') DEFAULT 'draft',
  remote_topic_id VARCHAR(80) NULL,
  remote_url VARCHAR(500) NULL,
  error_message TEXT NULL,
  image_suggestion VARCHAR(500) NULL,
  image_caption VARCHAR(500) NULL,
  video_suggestion VARCHAR(500) NULL,
  video_reason VARCHAR(500) NULL,
  quality_score INT NOT NULL DEFAULT 0,
  forum_match_score INT NOT NULL DEFAULT 0,
  specificity_score INT NOT NULL DEFAULT 0,
  duplicate_risk_score INT NOT NULL DEFAULT 0,
  author_member_id INT NULL,
  author_persona VARCHAR(255) NULL,
  rejection_reason VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);


CREATE TABLE topic_replies (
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

CREATE TABLE cron_runs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  status ENUM('success','partial','failed') DEFAULT 'success',
  message TEXT NULL,
  drafts_created INT NOT NULL DEFAULT 0,
  topics_posted INT NOT NULL DEFAULT 0,
  replies_posted INT NOT NULL DEFAULT 0,
  ran_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE forum_intelligence (
  id INT AUTO_INCREMENT PRIMARY KEY,
  forum_id INT NOT NULL UNIQUE,
  forum_name VARCHAR(255) NOT NULL,
  forum_description TEXT NULL,
  ai_focus TEXT NULL,
  seed_keywords TEXT NULL,
  avoid_topics TEXT NULL,
  topic_rules TEXT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);


CREATE TABLE author_personas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  member_id INT NOT NULL UNIQUE,
  display_name VARCHAR(190) NULL,
  persona_key VARCHAR(80) NOT NULL DEFAULT 'forum_member',
  persona_notes TEXT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);


CREATE TABLE youtube_highlight_topics (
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


CREATE TABLE news_topic_sources (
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
