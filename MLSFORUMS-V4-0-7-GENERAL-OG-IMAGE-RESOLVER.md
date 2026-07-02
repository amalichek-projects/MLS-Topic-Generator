# MLSForums Topic Generator v4.0.8 - General Article OG Image Resolver

This patch replaces one-off publisher image fixes with a broader article-image resolver.

## Changes

- Resolves Google News/RSS links to the final publisher article before image detection.
- Checks article images in this order: `og:image`, `og:image:url`, `og:image:secure_url`, `twitter:image`, `twitter:image:src`, JSON-LD images, `image_src`, `itemprop=image`, script/state image URLs, and likely hero images.
- Accepts trusted article CDN images even when the CDN domain differs from the publisher domain.
- Keeps blocking framework/logo/placeholder/legal/docs images such as Angular placeholder graphics.
- Adds `image=yes/no` to selected-story diagnostics so image behavior is visible from the dashboard.

No SQL update required.
