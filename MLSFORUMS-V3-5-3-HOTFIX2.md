# MLSForums Topic Generator v3.5.3 Hotfix 2

Fixes:
- When YouTube highlight mode is enabled, cron no longer falls back to generic MLS club topics if no new highlight videos are found.
- Blocks World Cup break/pause filler openings.
- Adds SQL utility to reset previously detected bad YouTube highlight rows after deleting those topics from approval queue.

Upload files, then optionally run:

sql/mlsforums-v3-5-3-reset-youtube-highlights.sql

Only run the reset if you deleted the bad YouTube highlight test topics and want them detected again.
