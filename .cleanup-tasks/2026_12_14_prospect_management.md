---
title: Prospect Management
created: 2026-12-14
ready: false
---

## Feature Flags

## Temporary Migrations

- database/migrations/2026_12_14_210356_tmp_backfill_prospect_management_addon.php

## Additional Cleanup

- Do not action this task until OLYMPUS-1736 has merged and the `prospectManagement` addon is sent for every tenant.
- Search for `TODO: Cleanup Task (prospect-management)` and follow the instructions at each site.

<!--
Only list cleanup that has no home in code. Do NOT restate obvious feature-flag
removals (keep the active path, drop the inactive path), and do NOT include file
paths or line numbers. For non-obvious changes, put a `TODO: Cleanup Task (<tag>)`
comment at the change site and reference the tag here — e.g.
"Search for `TODO: Cleanup Task (some-feature)`".
-->
