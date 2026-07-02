# MLSForums Topic Generator V3.5.3 - World Cup Highlight Engine

This release adds a YouTube-based World Cup highlight engine for MLSForums.

## What changed

- Bumps visible app version to `3.5.3`.
- Adds `app/YouTubeHighlightEngine.php`.
- Monitors official soccer YouTube channels using public YouTube RSS feeds.
- Supported channels:
  - FOX Sports
  - FIFA
  - TSN
  - OneSoccer
  - MLS
- Detects recent World Cup highlight / recap videos.
- Creates one candidate topic for every newly detected World Cup highlight video.
- Uses video ID deduplication so the same YouTube video is not posted twice.
- Sends topics to your existing draft / approval queue workflow.
- Skips generic MLS roster-break topics when highlight topics were created in that cron run.
- Keeps the v3.5.2 MLS-first and repetitive World Cup opener protections.

## Generated topic style

Example title:

```text
USA 2-0 Australia | Match Highlights & Discussion
```

Example body includes:

- plain YouTube video URL
- short discussion starter
- questions about turning points, standout players, and group/knockout impact

## Upgrade

Upload/overwrite the files in this package.

Run this SQL once:

```text
sql/mlsforums-v3-5-3-worldcup-highlight-engine.sql
```

The cron also auto-creates the `youtube_highlight_topics` table if needed.

## Notes

No YouTube API key is required. The engine resolves channel handles and reads public YouTube RSS feeds.

During the active World Cup, this should create more timely match recap / highlight discussion topics and fewer repetitive MLS break / roster filler topics.
