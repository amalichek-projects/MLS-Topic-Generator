# MLSForums Topic Generator v3.7 - Media Intelligence & Smart Routing

## Highlights

- Prioritizes player/team/current-event stories over generic summaries.
- Uses entity-weighted routing so passing player mentions do not send topics to the wrong club forum.
- Detects primary player, primary MLS team, primary national team, recommended route, and routing confidence.
- Keeps player-to-club routing only when the player is the primary subject and the story has MLS/club context.
- Routes international/World Cup stories to the World Cup forum when appropriate.
- Improves Open Graph image detection with JSON-LD, `image_src`, and `itemprop=image` fallbacks.
- Blocks Google News/logo thumbnails and uses real article images when available.
- Detects YouTube embeds already present inside article pages and embeds them when available.
- Adds clearer diagnostics with selected story type, route, confidence, and primary entity.
- Keeps source attribution internal only; no public Source footer is added to generated topics.

## Upgrade Notes

No SQL migration is required if you already installed v3.6. The app continues to auto-add missing news settings columns.

Recommended testing settings:

- Current News Chance: 100
- Minimum News Score: 3 to 5
- Skip Low-Value News Topics: enabled
- Featured Player News Monitoring: enabled

After upload, delete any unwanted draft/topic and run cron again.
