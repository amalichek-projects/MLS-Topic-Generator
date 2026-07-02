# MLSForums Topic Generator v4.0.1 - No-Candidate Cron Status Fix

This patch clarifies cron results when a run completes but does not create a topic.

## Changes

- A cron run with zero created/posted topics is no longer displayed as a scary failed run when the generator simply exhausted eligible candidates.
- Dashboard now labels these runs as `no eligible topic` while keeping database compatibility with the existing `partial` cron status enum.
- The Run Cron Now banner now shows the actual cron result message instead of always saying success.
- Version bumped to 4.0.1.

## Notes

No required SQL migration. Existing `cron_runs.status` values remain compatible: `success`, `partial`, and `failed`. True PHP/API exceptions still log as `failed`.
