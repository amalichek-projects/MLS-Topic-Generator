# MLSForums Topic Generator v4.0 – News Mix Scheduler

## What changed

v4.0 replaces the single **News chance** control with a weighted content mix scheduler.

New Settings section: **V4.0 Content Mix Weights**

Recommended starting mix:

- MLS News: 40
- World Cup Highlights: 20
- Player News: 15
- Transfers: 10
- Club Discussion: 10
- Evergreen: 5

These are weights, not required percentages. If cron chooses a queue that has no usable topic, it automatically tries the remaining queues in priority order instead of stopping.

## Video safety

FIFA / FIFA World Cup / FIFA TV YouTube videos remain blocked for automatic embeds because they often disable playback on third-party sites.

Preferred video sources remain:

- FOX Sports
- FOX Soccer
- Major League Soccer
- ESPN FC
- CBS Sports Golazo
- US Soccer
- Canada Soccer
- official club channels

## SQL

No manual SQL is required. The app auto-adds the v4.0 settings columns when Settings or Cron loads.
