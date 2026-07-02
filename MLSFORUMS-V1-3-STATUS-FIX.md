# MLSForums V1.3 Status Fix

This patch restores the stable approval behavior:

- `post_approval` sends no `hidden` flag.
- Invision Publisher group moderation handles the pending approval state.
- Generator records now save as `approval_queue`.
- No unsupported `approval_required` status is used.

After upload, optionally run:

```sql
sql/mlsforums-v1-3-status-fix.sql
```

This only cleans old rows that showed `unknown` in the dashboard.
