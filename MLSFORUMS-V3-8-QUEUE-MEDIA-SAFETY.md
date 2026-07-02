# MLSForums Topic Generator v4.0 – Queue + Media Safety

## What changed

- Added v4.0 queue behavior so cron no longer falls through to generic evergreen AI topics when the news/highlight queues are enabled but no strong candidate is posted.
- Added a configurable **World Cup highlight chance** setting.
- Kept **Current News chance** as the first queue weight. If set to 100, cron tries news first every run; lower values allow highlight runs more often.
- Blocked FIFA YouTube channels/videos from automatic embeds because FIFA frequently disables playback on third-party sites.
- Prioritized FOX Sports/FOX Soccer-style highlight embeds through the existing YouTube highlight engine.
- Improved Google News URL resolving so publisher pages are reached more reliably before Open Graph images are extracted.
- Improved article image fallback detection using `og:image`, `og:image:secure_url`, `twitter:image`, JSON-LD images, `image_src`, itemprop images, and likely article hero images.
- Added high-value news filtering to prevent generic, low-engagement topics from being generated.

## Suggested testing settings

- Current News chance: 60–80
- World Cup highlight chance: 40–60 during World Cup
- Minimum news score: 5+
- Require high-value player/team/news signal: enabled
- Skip low-value news topics: enabled

## Notes

No SQL file is required. The app auto-adds these settings columns if missing:

- `worldcup_highlight_chance`
- `news_require_high_value`

