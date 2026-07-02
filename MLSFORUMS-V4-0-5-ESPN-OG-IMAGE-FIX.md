# MLSForums Topic Generator v4.0.8

Fixes Google News publisher image resolution.

- Adds a Google News article decoder fallback for RSS article URLs that do not redirect cleanly.
- Improves ESPN/Yahoo/AP source article resolution so real publisher `og:image` tags can be detected.
- Allows trusted publisher CDN images such as `a1.espncdn.com` when tied to ESPN articles.
- Keeps the v4.0.4 safety behavior: if no safe article image is found, publish without an image instead of using a bad placeholder.

No SQL required.
