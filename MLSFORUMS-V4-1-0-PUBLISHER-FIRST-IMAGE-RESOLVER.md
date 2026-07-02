# MLSForums Topic Generator v4.1.0 - Publisher-First Image Resolver

This release replaces the fragile Google News RSS image flow with a publisher-first resolver.

## Changes

- Keeps direct publisher URLs when available.
- Attempts Google News decode when possible.
- If Google News cannot be decoded, searches by headline + publisher to find the real article URL.
- Fetches the publisher article and extracts images from og:image, twitter:image, JSON-LD, embedded state JSON, Sanity/NextJS data, and article image tags.
- Keeps the image diagnostics panel so each draft shows the original Google URL, resolved publisher URL, candidates, validation, and chosen image.
- Continues blocking obvious bad images such as framework assets, logos, icons, placeholders, and legal/docs pages.

No SQL is required.
