# MLSForums Topic Generator v4.1.8

See `MLSFORUMS-V4-0-1-NO-CANDIDATE-STATUS.md` for the latest cron status clarification patch.

# MLSForums Topic Generator v4.0

External MLSForums topic generator for Invision Community 4 with OpenAI generation, forum intelligence, author personas, optional follow-up replies, temporal awareness, sports reality validation, and TheSportsDB context injection.

## Latest Version

**v4.1.8 - Strict Media Validation**

- Rejects DuckDuckGo, favicon, logo, branding, placeholder, ad, and sponsor images.
- Requires stronger article/source confidence before embedding images.
- Validates YouTube embeds against meaningful story-title entities.
- Rejects unrelated cricket, advertising, finance, and casino video contexts.
- Falls back to no media when confidence is insufficient.
- No SQL migration required.

**v4.1.0 - No-Candidate Cron Status Fix**

- Clarifies zero-topic cron runs as no eligible topic instead of failed.
- Shows actual Run Cron Now result details on the dashboard.

**v4.0 - Stable Current News + Queue Engine**

v4.0 consolidates the 3.x current-news, World Cup highlight, media-safety, story-intelligence, and queue-fallback improvements into the recommended production release:

- V2 soccer live scores / 2-minute updates
- Real MLS and World Cup recent/next fixtures
- Match preview and reaction topic seeds
- Video highlight topic support
- Optional event details, timeline, stats, lineups, and TV data
- Cache controls to reduce API load
- Manual generation now supports OpenAI + SportsDB context
- Repetitive opener guard for phrases like "With the World Cup 2026 underway..."

## Upgrade

Run migrations in order if you have not already:

1. `sql/mlsforums-v3-1-sports-content-engine.sql`
2. `sql/mlsforums-v3-2-aands-v2-6-4-enhancements.sql`
3. `sql/mlsforums-v3-3-temporal-awareness.sql` if present; it is informational/no-op on some installs
4. `sql/mlsforums-v3-4-sports-reality-validation.sql` if present; it is informational/no-op on some installs
5. `sql/mlsforums-v3-5-sportsdb-context-engine.sql`

Then upload/overwrite all files.

## Recommended First Test

Before enabling cron:

1. Set Generation Mode to OpenAI.
2. Enable TheSportsDB topics.
3. Add your SportsDB API key.
4. Set MLS League ID to `4346`.
5. Generate a manual topic for an MLS club during the World Cup break.
6. Confirm it does not invent a recent MLS match.
7. Generate a World Cup match reaction/highlight topic using a verified match.

## Cron

Start slow:

- Every 4 hours
- 1 topic per run
- Draft or approval queue mode first

Review the first 20-30 drafts before increasing frequency.


## V3.5.3 - World Cup Highlight Engine

Adds YouTube RSS monitoring for FOX Sports, FIFA, TSN, OneSoccer, and MLS World Cup highlight videos. Every newly detected World Cup highlight becomes a candidate Match Highlights & Discussion topic routed through the existing draft/approval workflow.

## v3.5.8 Current News Mode

Current News Mode scans configured RSS/news feeds, scores fresh MLS/soccer stories, routes them to matching forums, and generates original SEO-friendly discussion topics from source facts. It does not iframe news articles. It can use remote article/Open Graph images and YouTube-compatible video embeds only.


## v4.1.0

Current-news retry and diagnostics hotfix. Failed/skipped news attempts no longer block fresh stories from being retried, and cron messages now show exact per-story rejection reasons.
