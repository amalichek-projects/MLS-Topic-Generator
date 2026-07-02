# MLSForums Topic Generator v4.0.8 - News Source + Fingerprint Fix

This patch improves current-news generation after v4.0.1.

## Changes

- Adds the MLSsoccer.com RSS.app feed to the default/current source pool.
- Auto-appends the MLSsoccer.com feed even if older Google-only sources are already saved.
- Treats USMNT, Canada Soccer, and World Cup match-result stories as eligible under the main MLS News queue.
- Improves story fingerprints by including key title words, preventing different USMNT/World Cup match stories from being collapsed into the same generic fingerprint.
- Bumps visible version to 4.0.8.

## Install

Upload over the existing `/tools/topic-generator/` folder. No SQL is required.
