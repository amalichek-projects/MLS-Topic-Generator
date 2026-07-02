-- MLSForums Topic Generator v4.0 optional SQL
-- The application auto-adds these columns on load. Run manually only if your host blocks ALTER TABLE from PHP.

ALTER TABLE settings ADD COLUMN worldcup_highlight_chance INT NOT NULL DEFAULT 35;
ALTER TABLE settings ADD COLUMN news_require_high_value TINYINT(1) NOT NULL DEFAULT 1;
