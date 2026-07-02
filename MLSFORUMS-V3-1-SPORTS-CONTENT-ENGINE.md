# MLSForums Topic Generator V3.1 - Sports Content Engine

This update builds on the V1.3 status-fix package and adds the MLS/World Cup enhancements requested after the manual test topic referenced the 2024 season.

## What changed

- Added current-year/current-season validation so generated posts are rejected if they refer to 2024 or 2025 as an upcoming season.
- Strengthened OpenAI prompts with current date/year context and World Cup 2026 context.
- Added opener variation guidance to avoid repetitive AI intros.
- Added MLS match preview/reaction topic support.
- Added World Cup 2026 match thread/reaction topic support.
- Added latest match highlight topic support for MLS and World Cup topics.
- Added optional TheSportsDB Premium seed support:
  - live soccer feed
  - recent league events
  - upcoming league events
  - highlight-style seed ideas when video/highlight fields are present
- Added a `SportsDBClient` helper.
- Added a `ContentGuard` helper.
- Added first-reply generation method in `OpenAIClient` for the next reply-posting workflow.
- Added admin settings for the sports content engine.

## Upgrade steps

1. Upload the updated files over the existing generator files.
2. Run this SQL migration once:

```sql
sql/mlsforums-v3-1-sports-content-engine.sql
```

3. Open Settings and save the page once.
4. Optional: add your TheSportsDB Premium API key.
5. Optional: add TheSportsDB league IDs for MLS and World Cup if you want event-driven topic seeds.
6. Run a manual cron test.

## Important

The generator still respects your existing posting mode. If you use Approval Queue mode, continue using the Invision author group moderation setup already configured.

The first-reply generator helper is included in code, but automatic reply posting is intentionally not forced into this build because reply API behavior varies by Invision install. This keeps the update safer while preparing the next step.
