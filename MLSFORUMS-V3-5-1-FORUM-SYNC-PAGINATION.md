# MLSForums Topic Generator V3.5.1 - Forum Sync Pagination Fix

This maintenance update fixes Forum Intelligence sync when Invision returns forums in multiple pages or nested child/subforum structures.

## Fix

- `app/InvisionApi.php`
  - Fetches paginated `/api/forums/forums` responses using `perPage=100&page=N`
  - Deduplicates forum IDs
  - Flattens nested children/subforums/forums/nodes/items
  - Returns a unified `results` array to Forum Intelligence

## Why

The V3.5 sync could only show forums returned in the first API response. After adding all MLS club forums, some newly-created club forums may not appear on:

`/tools/topic-generator/settings.php`

## Install

Upload/overwrite the files, then click:

`Settings > Sync forums from Invision`

No SQL is required.
