# MLSForums Topic Generator v4.0 - Stable Release

v4.0 is the first consolidated production release after the 3.x current-news, media-safety, story-intelligence, news-mix, and queue-fallback updates.

## What changed

- Bumps the visible application version to `4.0` throughout the admin interface, cron output, user agent strings, and docs.
- Keeps the v3.9 weighted content mix scheduler, but labels it as the v4.0 production scheduler.
- Keeps queue fallback enabled so cron tries the next strongest queue instead of ending with zero output when one queue has no usable story.
- Keeps current-news story fingerprint checks, URL checks, local draft checks, and title-similarity duplicate protection.
- Keeps approved-channel YouTube/World Cup highlight handling and FIFA embed blocking.
- Keeps Google News source-image protection so generated topics do not use Google logo/redirect thumbnails as post images.
- Keeps forum routing intelligence for MLS news, club-specific news, USMNT/Canada Soccer, player news, transfers, and World Cup topics.

## Upgrade

Upload/overwrite the full `topic-generator` folder.

No required SQL migration is needed if v3.9.1 was already installed. The app continues to auto-add the existing v3.9/v4.0 settings columns when Settings or Cron loads.

Optional marker file:

```sql
sql/mlsforums-v4-0-stable-release.sql
```

## Recommended settings

Starting content mix:

- MLS News: 40
- World Cup Highlights: 20
- Player News: 15
- Transfers: 10
- Club Discussion: 10
- Evergreen: 5

For a stricter current-news site, raise `Minimum news score` and keep evergreen low.
