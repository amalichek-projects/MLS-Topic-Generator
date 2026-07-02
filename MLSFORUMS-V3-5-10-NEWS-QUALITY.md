# MLSForums Topic Generator v3.5.12 — News Quality Release

This release polishes the current-news engine introduced in v3.5.8/v3.5.9.

## Changes

- Removed public `Source:` footer from generated current-news topics.
- Keeps source URL, publisher, headline, publish date, score, and status internally in `news_topic_sources`.
- Added reviewer-only source card on the Edit Draft screen.
- Fixed the `Meta Description = Array` bug by safely flattening array responses from OpenAI.
- Improved news rewrite prompt so posts use more concrete facts and less generic AI filler.
- Instructs the AI not to include publisher credits, source URLs, or source footers in public post bodies.
- Improved title cleanup to remove publisher suffixes such as `- ESPN`, `- Yahoo Sports`, or `| MLSsoccer.com`.
- Updated app version to `3.5.12`.

## SQL

No database schema change is required if v3.5.9 SQL was already run.

The existing `news_topic_sources` table continues to store internal source data for diagnostics and duplicate detection.

## Recommended testing

1. Keep Current News Mode enabled.
2. Set News Topic Chance to 100 temporarily.
3. Set Minimum News Score to 2 or 3 for testing.
4. Run cron manually.
5. Open a news draft and confirm:
   - No public `Source:` footer appears in the topic body.
   - Meta description is normal text, not `Array`.
   - The Edit Draft screen shows the internal source card.
