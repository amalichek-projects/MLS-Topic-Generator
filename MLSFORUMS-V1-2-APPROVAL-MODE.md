# MLSForums V1.2 Approval Mode Fix

This version reverts Approval Queue posting to the stable workflow:

- `post_approval` sends a normal topic create request with `forum`, `title`, `post`, `author`, and `tags`.
- It does **not** send `hidden=1`.
- Invision should place the topic into pending approval based on the posting member's group settings.

Required Invision group settings for author accounts:

- Require approval before content shows: **Yes**
- Bypass content moderation: **No**

Why this matters:

On this MLSForums IC4 install, `hidden=1` created a hidden topic with an **Unhide** action, not the desired approval workflow. The correct local behavior is to rely on the author group's moderation requirement.

If a generated topic shows an **Approve** action, it is approval-required content. If it shows **Unhide**, it was posted hidden instead.
