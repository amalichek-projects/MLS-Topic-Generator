# MLSForums Topic Generator v4.0 – Google News Source + Image Fix

This hotfix improves Google News RSS article resolution and Open Graph image detection.

## Fixes

- Prevents Google intermediate pages from resolving to Google asset URLs such as `fonts.googleapis.com`.
- Blocks Google/static/font/analytics URLs from being saved as the internal news source URL.
- Ranks likely publisher article URLs higher when resolving Google News RSS links.
- Improves `og:image`, `og:image:secure_url`, `twitter:image`, JSON-LD image, and hero-image detection by ensuring the real publisher page is fetched first.
- Keeps FIFA YouTube auto-embeds blocked; FOX Sports/FOX Soccer and other approved channels remain preferred.

No SQL changes are required.
