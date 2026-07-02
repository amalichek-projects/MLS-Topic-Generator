# MLSForums Topic Generator V3.4 - Temporal Awareness Engine

V3.4 fixes stale sports wording such as saying the World Cup is "just around the corner" after the tournament has already started.

## What changed

- Adds `app/TemporalAwareness.php`.
- Injects the current date into OpenAI topic selection and topic generation.
- Classifies topics internally as future event, current/ongoing event, past match reaction, or historical discussion.
- Rejects stale World Cup phrasing once World Cup 2026 is underway.
- Rejects old MLS season references when they are written as future/upcoming.
- Encourages forward-looking fan discussion even when reviewing completed matches.

## Examples

Bad after World Cup kickoff:

- World Cup 2026 is just around the corner
- final preparations for the tournament
- leading up to the tournament

Good after World Cup kickoff:

- With World Cup 2026 underway...
- After Canada's draw with Bosnia...
- Heading into the next Group D match...
- What should the USMNT change next?

## Upgrade

Upload the package over the existing `/tools/topic-generator/` folder.

Run this migration for your records:

```sql
sql/mlsforums-v3-3-temporal-awareness.sql
```

There are no required database column changes from V3.2.

## Recommended before cron

Run 5-10 manual tests from the admin before enabling automated cron posting. Review especially World Cup and USMNT/Canada topics.
