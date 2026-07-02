# MLSForums Topic Generator v3.5.5

## Release name

Tournament Mode Mix

## What changed

- Keeps existing Topics/run behavior.
- During World Cup, each cron run has about a 50% chance to create one YouTube World Cup highlight/moment topic.
- If no YouTube video is found, cron now continues to normal topic generation instead of stopping with zero topics.
- YouTube highlight/moment topics remain authored by MLS Data, member ID 10.
- Normal AI discussion topics continue using persona rotation.
- Removed generic World Cup break/pause fallback seeds.
- Added stricter rejection for World Cup break/pause and playoff-push-after-break filler wording.

## SQL

No SQL changes are required.
