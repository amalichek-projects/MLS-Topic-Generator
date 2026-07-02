# MLSForums Topic Generator v4.0.8 - Publisher OG Image Fetch Fix

This patch improves general article image detection when publishers block obvious bot user agents.

## Fixes

- Uses normal browser-style user agents when fetching article HTML for `og:image` detection.
- Retries article fetches with a Google referer for publishers that serve incomplete HTML to generic bots.
- Improves detection for valid publisher images such as Sportskeeda `staticg.sportskeeda.com/editor/...jpg`.
- Keeps prior placeholder/logo/framework image blocking from v4.0.7.
- No SQL changes required.
