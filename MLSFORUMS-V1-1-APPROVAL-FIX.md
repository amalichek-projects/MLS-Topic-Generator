# MLSForums V1.1 Approval Fix

This patch changes Approval Queue posting to explicitly send `hidden=1` in the Invision REST API topic create payload.

Invision moderation values:

- `hidden=0` published / unhidden
- `hidden=1` pending moderator approval
- `hidden=-1` hidden by moderator

## What changed

- `post_approval` now creates topics with `hidden=1`
- `post_hidden` now uses `hidden=-1`
- Dashboard status now saves successful approval posts as `approval_required`
- Duplicate topic update logic remains unchanged

## Required API key permissions

Enable:

- `GET /forums/forums`
- `GET /forums/topics`
- `POST /forums/topics`
- `GET /forums/topics/{id}`
- `POST /forums/topics/{id}`

## Test

Run cron once. The new topic should be pending approval and should be approvable by staff.
