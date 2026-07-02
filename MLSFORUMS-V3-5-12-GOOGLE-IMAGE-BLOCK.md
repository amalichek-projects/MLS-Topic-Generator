# MLSForums Topic Generator v3.5.12 - Google News Image Block

Fixes article image handling for Google News RSS feeds.

## Changes
- Blocks Google News / googleusercontent / gstatic logo thumbnails from being inserted into topics.
- Prefers the original article Open Graph image over RSS thumbnails.
- Supports `og:image`, `og:image:secure_url`, and `twitter:image` from the resolved source article.
- If the original source image cannot be resolved, no image is inserted instead of showing a Google News icon.
- No SQL changes required.
