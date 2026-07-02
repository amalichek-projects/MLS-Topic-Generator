# MLSForums Topic Generator v4.1.0 - Article Image Diagnostics

This patch focuses on diagnosing and improving article image extraction across mixed news publishers.

## Changes

- Adds detailed image resolver diagnostics to cron debug output.
- Stores image diagnostics on the internal news source record for reviewer inspection.
- Shows an expandable Image Diagnostics block on the Edit Draft page.
- Logs original RSS URL, resolved publisher URL, article HTML byte count, candidate images, candidate rank, rejection state, and final chosen image.
- Expands general image extraction for escaped JSON/state data, Sanity CDN images, Sportskeeda images, ESPN CDN image URLs, JSON-LD, Twitter image tags, Open Graph image tags, srcset, and article image fallbacks.
- Adds trusted handling for `cdn.sanity.io` / Sanity CMS and Sportskeeda image hosts while keeping placeholder/logo blocking.

## SQL

No manual SQL is required. Existing settings/schema remain compatible.
