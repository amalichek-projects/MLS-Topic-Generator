# MLSForums Topic Generator v4.0.8

Hotfix for current-news creation after v4.0.2.

## Changes

- Failed or skipped news attempts no longer permanently block the same story as already used.
- Duplicate/news-source checks now only treat actual draft/queued/posted stories as used.
- Cron diagnostics now include the selected story title with the exact skip/failure reason when a news candidate is rejected.
- Version labels updated to v4.0.8.

No SQL changes required. Existing failed/skipped rows can remain in the database; this version ignores them for duplicate blocking.
