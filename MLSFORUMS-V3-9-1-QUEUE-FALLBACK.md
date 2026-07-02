# MLSForums Topic Generator v4.0 - Queue Fallback Fix

## Changes
- Fixes v4.0 cron runs ending with 0 topics when the selected weighted queue has no usable item.
- After weighted queues fail, cron now tries a broad news fallback.
- If broad news fails, cron tries approved-channel World Cup highlights.
- If both fail and Evergreen has a non-zero weight, cron enters the legacy evergreen generator instead of stopping.
- Improves dashboard/cron messages to identify v4.0 queue fallback behavior.

## SQL
No SQL is required. The app auto-adds existing v4.0 settings columns.
