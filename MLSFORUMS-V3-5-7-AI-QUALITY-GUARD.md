# MLSForums Topic Generator v3.5.7

## Release name

AI Quality Guard

## Changes

- Rejects generated content containing bracketed placeholders such as `[Player Name]`, `[National Team]`, `[Club]`, or `[Star Player]`.
- Strengthens prompt rules so OpenAI must not output fill-in variables.
- Hard-blocks additional repetitive tournament filler including:
  - during the World Cup
  - transfer targets during the World Cup
  - young talent during the World Cup
  - MLS players impacting the World Cup
  - World Cup in full swing
  - Who's Shining?
- Replaces World Cup forum AI seed pool with safer specific topics that do not rely on generic MLS-player placeholder language.
- Keeps v3.5.6 behavior: YouTube topics post as MLS Data, normal AI topics use personas, and cron falls back to normal topics when no YouTube candidate is found.

## SQL

No SQL changes required.
