# MLSForums Topic Generator V3.5 - TheSportsDB Context Engine

V3.5 connects TheSportsDB match data directly into the OpenAI prompt so the generator can create factual MLS, World Cup, live score, match preview, match reaction, and highlight topics without inventing matches.

## What Changed

- Bumps visible header/footer version to 3.5.
- Adds V2 2-minute soccer live score support.
- Adds V2 next schedule support where available.
- Adds verified SportsDB prompt context before OpenAI writes.
- Adds optional event details, timeline, stats, lineups, TV, and highlight lookup.
- Adds cache controls to avoid excessive API calls.
- Improves manual Generate Draft so it can use OpenAI + SportsDB context, not just the fallback template generator.
- Rejects repetitive stock openers such as "With the World Cup 2026 underway...".
- Continues V3.4 sports reality validation so MLS pause / World Cup timing issues are blocked.

## SportsDB Settings

Go to Settings > MLS / World Cup Sports Content Engine.

Recommended values:

- TheSportsDB API Key: your premium key
- MLS League ID: `4346`
- Enable TheSportsDB topics: ON
- Use V2 2-minute live scores: ON
- Use SportsDB video highlights: ON
- Use V2 schedule endpoints: ON
- Pull event details/timeline/stats/lineups/TV: OFF at first, ON later if you want richer topics
- Cache minutes: 10

World Cup League ID is optional and should be set to the correct SportsDB league/tournament ID for the 2026 World Cup if you want World Cup-specific recent/next event feeds from SportsDB.

## Upgrade

1. Upload/overwrite files.
2. Run `sql/mlsforums-v3-5-sportsdb-context-engine.sql`.
3. Open Settings and verify the SportsDB options.
4. Run manual test topics before enabling cron.

## Safety Rule

OpenAI is instructed to use only verified SportsDB facts for match-specific claims. If a match is not present in the verified context, it should not say the team played last night, won/lost recently, has a verified highlight, faces a specific next opponent, or has a specific standings position.
