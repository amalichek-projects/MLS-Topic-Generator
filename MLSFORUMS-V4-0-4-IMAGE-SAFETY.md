# MLSForums Topic Generator v4.0.8

Image safety hotfix.

- Rejects unrelated framework/developer Open Graph images such as Angular/React/Vue placeholder assets.
- Rejects license/legal/docs pages when resolving Google News redirects.
- Requires detected news images to match the article source domain or known trusted soccer/media image domains.
- If no safe article image is available, the topic is created without an image instead of using a bad placeholder.
- No SQL required.
