# MLSForums Topic Generator V3.2

This build ports the applicable AliensAndSpace V2.6.4 generator enhancements into the MLSForums package while keeping the V3.1 MLS / World Cup Sports Content Engine.

## Added from AliensAndSpace V2.6.4

- Randomized human-style topic openers.
- Optional custom opener pool in Settings.
- Natural length variation for less repetitive posts.
- Delayed follow-up reply queue.
- Reply probability, delay window, and per-cron reply throttling.
- Reply display cards on the edit/review screen.
- Cron run tracking for replies posted.
- Auto-created/auto-upgraded `topic_replies` table.

## MLS-specific retained/enhanced

- Current-season guard to prevent outdated references like “looking ahead to the 2024 season.”
- MLS match previews and reactions.
- World Cup 2026 match threads, previews, reactions, and highlight seeds.
- Latest match highlight topic ideas.
- Optional TheSportsDB Premium seeds.
- MLS/World Cup/USMNT/Canada Soccer prompt tuning.

## SQL upgrade

For an existing V3.1 install, run:

`sql/mlsforums-v3-2-aands-v2-6-4-enhancements.sql`

If you have not yet applied V3.1, run the V3.1 SQL first, then V3.2.
