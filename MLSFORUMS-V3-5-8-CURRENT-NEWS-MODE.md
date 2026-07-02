# MLSForums Topic Generator v3.5.8 — Current News Mode

## What changed

v3.5.8 adds a current-news layer so cron runs can create topics from fresh MLS/soccer news instead of leaning mostly on speculation, transfer-window filler, or generic player-performance prompts.

## New behavior

- Scans configurable RSS/news feeds for recent MLS, MLS club, USMNT, Canada Soccer, and World Cup 2026 stories.
- Scores stories by newsworthiness, with boosts for official roster moves, signings, injuries, coaches, stadium/development news, match results, Messi/Inter Miami, USMNT, Canada Soccer, and MLS club names.
- Deduplicates by source URL and similar headline before creating a draft/topic.
- Routes stories toward the best matching forum using team/player/forum-name matching.
- Uses OpenAI to write original SEO-friendly forum discussion copy from facts only.
- Does not embed news articles in iframes.
- Can place a remote Open Graph image at the top of the topic when available.
- Embeds videos only when they are YouTube-compatible.
- Adds a source attribution link at the bottom of the topic.

## Recommended settings

- Generation mode: OpenAI
- Enable current MLS/soccer news topics: Yes
- News chance per cron run: 70
- Lookback hours: 48
- Minimum news score: 5
- Use remote article/Open Graph image: Yes
- Embed videos only when YouTube-compatible: Yes

## Installation notes

Upload this package over the existing `/tools/topic-generator/` folder.

The app auto-adds the new database columns/tables when Settings or Cron loads. A manual SQL file is also included:

`sql/mlsforums-v3-5-8-current-news-mode.sql`

Use the manual SQL only if your server does not allow the app to auto-upgrade the schema.

## Important copyright/SEO note

The generator is designed to rewrite from facts, not copy article wording. It stores the source link for attribution and uses remote images only when available from article metadata. It does not download or rehost images.
