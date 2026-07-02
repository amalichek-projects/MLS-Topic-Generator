# MLSForums Topic Generator v3.6 - Player News Engine

This release moves the current-news layer from basic RSS topics toward an AI editor that prioritizes player and club stories.

## Added

- Featured Player News Engine.
- Admin textarea for monitored players and coaches.
- Automatic Google News RSS searches for featured players.
- Strong priority boosts for player-specific stories, transfers, signings, injuries, suspensions, goals, records, awards, and match-winning moments.
- Lower priority / skip behavior for streaming, ticket, travel, merchandise, and generic broad update stories.
- News diagnostics now include story type, detected players, detected teams, and selection reason.
- Better news prompt guidance for player-focused topics.
- Improved tags to include detected players and teams.

## Notes

No manual SQL is required if auto-upgrade is allowed, because the app creates the new settings columns automatically. A SQL migration is included for manual upgrades.
