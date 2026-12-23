# Log

**`Log\AssetLog`** (`asset-log.jsonl`, one entry per line, so recording is an append) records every compression and every deletion in the enabled containers, each entry with a `type`. It stores a user's name, never the email address, and a `source` (`Source`; a compression is `TOOLS` or `CLI`), from which the log page fills "By" with "Command line" when there was no user; `visibleTo()` limits entries and totals to the containers a user can view.

A restore marks the compression instead of removing it; `compressionTotals()` counts only what is still compressed.

## Deletions

Deletions come from `Listeners\LogAssetDeletion`, which reads the size and usage on `AssetDeleting` (the file is gone by `AssetDeleted`) and writes on `AssetDeleted`, so a cancelled deletion isn't logged. The addon's own delete paths wrap `delete()` in `Source::during()`; anything else is told apart by the route it happens in.

## The page and its place in the menu

The menu items rely on each page having its own URL (`overview`, `compress`, `duplicates`, `missing`, `log`), with the before and after page under `compress`: Statamic 6 has no way to set an item's active pattern, it derives it from the URL. The Log page has a permission of its own (`view asset log`); without it, `logUrl` is null and the tab and "View log" buttons are left out. The Compression page needs `compress assets` in the same way (`compressionPageUrl`), while the Saving column on the Overview only needs `view asset usage`.

The Compression page is `AssetUsage.vue` with `view: 'compression'`, which asks `assets` for `compression=all|compressible|compressed` and leaves out deleting and the usage-only filters. "Compressed" is read from the log rather than the backups, so it holds after the originals are pruned.
