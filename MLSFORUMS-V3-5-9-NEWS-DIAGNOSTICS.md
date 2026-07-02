# MLSForums Topic Generator v3.5.9 — News Diagnostics & Better Current News

This release refines v3.5.8 Current News Mode.

## What's new

- Adds visible News Engine diagnostics in Settings after a cron run.
- Logs how many RSS items were found, scored, rejected, deduped, and selected.
- Expands default Google News RSS sources to cover all 30 MLS club forums.
- Auto-upgrades the old v3.5.8 default RSS source list to the expanded v3.5.9 defaults when unchanged.
- Improves Google News title cleanup by removing publisher suffixes from topic titles.
- Improves source cleanup and duplicate detection.
- Improves news scoring for club, player, roster, coach, injury, stadium, expansion, match-result, playoff, USMNT, Canada Soccer, and World Cup 2026 stories.
- Improves forum routing with aliases for all MLS clubs.
- Tightens the OpenAI news prompt so topics are more factual and less generic.
- Keeps normal news articles as source links only; only YouTube-compatible videos are embedded.
- Keeps remote images linked without downloading or rehosting.

## Upgrade

1. Upload the `topic-generator` folder over your existing `/tools/topic-generator/` folder.
2. Run:
   `sql/mlsforums-v3-5-9-news-diagnostics.sql`
3. Open Settings and save once.
4. While testing, set **News chance per cron run %** to **100** and **Minimum news score** to **2 or 3**.
5. Run cron manually and review the new **Last news diagnostics** box in Settings.

## Recommended testing settings

- Enable current MLS/soccer news topics: ON
- News chance per cron run: 100
- Lookback hours: 48
- Minimum news score: 2 or 3 while testing, then 5 for normal production
- Use remote article/Open Graph image: ON
- Embed videos only when YouTube-compatible: ON

