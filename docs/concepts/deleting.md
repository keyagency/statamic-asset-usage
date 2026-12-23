# Deleting and the trash

How an asset is deleted, kept and put back. What may be deleted at all is decided by `Usage\Unused` and `Usage\FreshUsages`, see [usage-index.md](usage-index.md#safety-rails).

## Trash and lock

- **`Trash\Trash::delete()`** is how the addon deletes an asset; both `AssetUsageController::deleteAssets()` and `UnusedCommand` go through it. It copies the file to `storage/statamic/asset-usage/trash/{uuid}/` first (`AssetCopy`, checked against the size on the disk) and leaves the asset alone when that fails. The uuid goes into the log entry through `Trash::current()`, and a restore starts from that entry. Deletions made elsewhere skip the trash on purpose.
- **`Support\FileLock`** lets one merge, deletion or restore run at a time, on the Tools page and in the command. Each checks first and changes files after: two merges in opposite directions deleted both files. Whatever such an action checks has to be checked inside the lock. It isn't reentrant, so `Trash::delete()` doesn't take it itself. The command takes it per batch of 100 and gives it up after `Defaults::$deleteSeconds`, because the lock frees itself after five minutes. Statamic's own deletions don't take part.
- A restore never overwrites a file, and calls `syncOriginal()` before `save()`: without it Statamic reads the new asset as a rename from an empty path.
- `deleteAssets()` stops after `DELETE_SECONDS` and returns the ids it didn't get to in `remaining`; the page sends those again. Copying from a remote disk takes longer than a request may.

## Statamic's own Delete action

**`Actions\DeleteAsset`** replaces Statamic's Delete action by sharing its handle, for every item type, so anything that isn't an asset or a folder goes to the parent. `toArray()` runs once per row in the asset browser and reads the index only; `run()` in `block` mode reads the content itself. The warning is a component of its own (`asset-usage-delete-warning`, fed by `usage`), because Statamic shows a `warningText` as one line. The collection or taxonomy it names comes from `Usage::$group`, a handle stored in the index so a row needs no entry lookup; the title is looked up when shown. The refusal is a toast Statamic makes itself, so `message()` strips `<` and `>`.
