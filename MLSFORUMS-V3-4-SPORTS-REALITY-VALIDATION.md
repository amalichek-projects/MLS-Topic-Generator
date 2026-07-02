# MLSForums Topic Generator V3.4 - Sports Reality Validation

V3.4 adds a conservative sports reality layer on top of V3.3 temporal awareness.

## Main fixes

- Bumps the visible header/footer version to 3.4.
- Adds `app/SportsReality.php`.
- Detects the 2026 MLS pause for the FIFA World Cup.
- Rejects generated MLS club posts that invent recent matches, yesterday/last-night results, specific upcoming opponents, streaks, or unverified standings claims during the MLS pause.
- Pushes MLS club topics during the pause toward transfers, roster reset, midseason review, World Cup-player discussion, and what happens when MLS resumes.
- Adds stronger prompt rules: do not invent match facts unless SportsDB/verified seed data supplies the opponent, score, date, or highlight.

## SQL

No SQL changes are required for V3.4. Upload/overwrite the files and test manual generation before enabling cron.
