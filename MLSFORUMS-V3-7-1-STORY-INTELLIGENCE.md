# MLSForums Topic Generator v3.7.1 – Story Intelligence

This maintenance release improves duplicate prevention for current-news topics.

## Changes

- Adds story fingerprinting for current-news articles.
- Clusters similar stories before topic generation.
- Prevents duplicate topics when different publishers or different headlines cover the same event.
- Stores a normalized story key such as `pochettino-usmnt-contract-extension-2030` in generator history.
- Marks duplicate current-news candidates as `skipped` instead of failed.
- Keeps URL/title duplicate checks from previous versions.

## Example

These should now be treated as the same story:

- Pochettino Receives Contract Extension Amid World Cup Focus
- Pochettino Offered Extension to Lead USMNT Through 2030 World Cup
- US Soccer wants to keep Pochettino through 2030

## SQL

No manual SQL is required. The app auto-adds the optional `story_fingerprint` column to `news_topic_sources`.
