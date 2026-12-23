# Release Notes

## 1.8.0 (2026-12-23)

### What's new
- Files deleted from the Tools page or with `asset-usage:unused --delete` go to a trash. They can be restored from the Log for 30 days, including alt text and focal point (`trash_days`).
- Deleting an asset in Statamic's asset browser lists where it is still used, with the collection or type of content. It can also be blocked (`assets_in_use`).
- Assets used in templates, styles and scripts count as used, with the file and line number (`templates` in `scanned_types`, `template_paths`).
- The Overview can list used images without alt text. The text is filled in from the list, or the image is marked as decorative.
- A Duplicates page lists files with the same contents. References are moved to the file you keep, and the others go to the trash. This has a permission of its own, Delete duplicate files.
- A Missing files page lists content and templates that refer to a file that does not exist, with files elsewhere that have the same name.
- `asset-usage:prune-trash` deletes files older than `trash_days`, daily through the scheduler.

### What's improved
- The usage lists on the Overview and in the asset editor name the collection or taxonomy, and use the names of Statamic's menu for the rest.
- The content is read again right before a deletion, so an asset that came into use through a deploy or an import is skipped.
- "Delete all unused" is no longer limited to 500 assets at a time.
- Assets that could not be deleted are reported in one notification.
- The header has the same height on every tab.
- The disclaimer and the credits are on every page of the addon.

### What's fixed
- Short texts on the Tools pages and in the asset editor were missing on Statamic 6.0 to 6.8.
- Assets with brackets, spaces, quotes or `&` in their file name are recognised everywhere, not only in assets fields.
- URLs followed by a fragment, such as `/assets/report.pdf#page=2`, count as usage.
- Images on form field options, preview images of sets and assets on user groups count as usage.
- Content saved while the usage data is being refreshed is no longer missed.
- `asset-usage:unused --json` prints an empty list when no asset is unused.

### Upgrading
Refresh the usage data once after updating, on the Overview or with `php please asset-usage:index`. Until then it is reported as out of date, nothing can be deleted from the Tools page or with the command, and the asset browser does not show where an asset is used when you delete it.

Deleting duplicates needs the new permission Delete duplicate files. Give it to the roles that should have it; super users can do it right away.

## 1.7.3 (2026-12-22)

### What's fixed
- An asset used in more than 250 places no longer shows as unused once the listed places are gone.
- Replacing an asset without deleting the original keeps the original's usages that Statamic does not update, such as those in navigations.
- An asset placed in a draft of a published entry counts as used as soon as the draft is saved.
- Notifications no longer show characters such as `&` as HTML codes on Statamic 6.44.3 and later.

### Upgrading
Refresh the usage data once after updating, on the Overview or with `php please asset-usage:index`. Until then, assets in drafts saved before the update can still show as unused, as can originals that were replaced but not deleted.

## 1.7.2 (2026-12-09)

### What's fixed
- The comparison on the Compression page no longer flickers in "Fit" mode at some window widths, where scrollbars kept appearing and disappearing. (Thanks @waldemar-p)
- The handle of the slider no longer sticks out of the image at either end.

## 1.7.1 (2026-11-18)

### What's fixed
- The deletion and compression totals, the active tab, the progress bars and the green icons follow dark mode. (Thanks @AlexJFox)
- The tabs above the Overview, the Compression page and the Log no longer show a vertical scrollbar.

## 1.7.0 (2026-10-19)

### What's improved
- A PDF lists up to 10,000 assets instead of 1,000. It is made in parts of 500 that the browser joins into one file, so no single request runs long.
- The thumbnails in a PDF take about 40% less space.

### What's fixed
- The filters on the Overview and the Compression page are as wide as their longest option, so no option is cut off.

## 1.6.0 (2026-10-19)

### What's new
- Progress on the Overview and the Compression page while the usage data is checked or images are analysed, also after reloading the page.
- The check and the analysis can be stopped. Stopping the check keeps the usage data as it was; stopping the analysis keeps what was analysed so far.

### What's changed
- The Overview and the Compression page show the list, its filters and its buttons only once there is something to list: after the first check, or the first analysis.

### What's fixed
- A check or analysis that died (no queue worker, out of memory or time) showed as running forever. After 15 minutes without progress the page now says it did not finish and why, and so does `asset-usage:doctor`.
- The "Refresh usage data" button could be pressed again while a check was running.
- Before the first check, the Overview spoke of "this asset", or of usage data collected for other settings.

### What's improved
- Without a queue worker, the check and the analysis run after the response. The page follows their progress either way, also where PHP doesn't run as PHP-FPM and the browser keeps waiting for the button's request.

## 1.5.1 (2026-10-13)

### What's fixed
- The table on the Log page fits on a laptop screen, and file names wrap at hyphens instead of mid-word.

## 1.5.0 (2026-10-12)

### What's new
- Dashboard widget with the number of unused assets, the images that can get smaller and the space freed. Add `'asset_usage'` to `widgets` in `config/statamic/cp.php`.

## 1.4.0 (2026-10-08)

### What's new
- Download current view (PDF) on the Overview and the Compression page: the list as it is filtered and sorted, with thumbnails, the active filters and a link to each asset in the Control Panel. A PDF lists at most 1,000 assets and says so when more match.
- The filters, the sort and the page are in the URL, so a link opens the list with them set.

### What's improved
- The deletion totals on the Overview are shown in the same bar as the compression totals on the Compression page.

### Upgrading
The addon now depends on `dompdf/dompdf`, which `composer update` installs. The thumbnails for the PDF are kept in `storage/statamic/asset-usage/thumbnails`.

## 1.3.2 (2026-10-07)

### What's new
- Compress selected: tick images on the Compression page and compress only those.
- `asset-usage:compress` compresses every image that can get smaller from the command line, with `--container`, `--dry-run`, `--analyze` and `--json`.
- `asset-usage:analyze --container` analyses one container.

### What's improved
- Sorting on Saving puts the images that can get smaller first, in either direction.
- The log shows "Command line" under By for what a command did, and says when a compression came from `asset-usage:compress`.
- The Compression page names the button that analyses, and lists the commands for the command line.

### What's fixed
- The Control Panel and the command line saw each other's analysis as out of date when only one of them found pngquant. pngquant is now also looked for in `/opt/homebrew/bin`, `/usr/local/bin` and `/usr/bin`.
- An image the addon compressed is no longer offered again after a settings change, which would encode it again and lose quality. To compress it with other settings, restore the original first.

### Upgrading
If the web server finds pngquant now and didn't before, the Compression page says the settings changed. Analyse once more.

## 1.3.1 (2026-10-06)

### What's new
- Compress all: a button on the Compression page that compresses every image that can get smaller, after a warning, with a progress bar.
- New permission: View log. The Log page now needs it; give it to roles that should keep seeing the log.

### What's improved
- The Compression page is only there for users with the Compress images permission. Without it the page had nothing to do; the Saving column on the Overview stays.

### What's fixed
- The asset editor shows the Compression part for every image, also when compressing wouldn't help or the image wasn't analysed yet, instead of nothing.

## 1.3.0 (2026-10-06)

### What's new
- Compress images from the Tools page or the asset editor. Images that can get smaller get a View compression button, which compares the original and the result first, with a slider or side by side. The original is kept for 30 days and can be restored.
- The Tools page says when the image driver's PHP extension, a format or pngquant is missing on the server.
- New `compression` settings in the config, added to a published config by the update script.
- New permission: Compress images.
- A Compression page with the images that can get smaller and the ones the addon compressed.
- A log of every compression and every deleted asset, wherever it was deleted, with who did it and whether a deleted asset was still in use.
- New commands: `asset-usage:analyze`, `asset-usage:prune-originals` and `asset-usage:log`.
- Sort the asset browser by the "Used" column (flat-file sites).
- In the asset editor, usage and compression sit in a section of their own, headed with the addon's name.
- The Tools page lists assets in columns: name, size, resolution, DPI, saving, last modified and usage. Click a column heading to sort by it, and click again to reverse the order.
- Resolution for images, and DPI for JPEG and PNG files that declare one.

### What's improved
- "Used in X places" opens the details itself, instead of a separate Details button.
- `asset-usage:index` and `asset-usage:unused` show a progress bar.

## 1.2.0 (2026-09-23)

### What's new
- Sort the Tools page by date: newest first or oldest first.
- German, French, Spanish and Italian translations.

### What's fixed
- The first content save on a fresh install builds the usage data, instead of being ignored until it was built by hand.
- The Tools page no longer shows assets as unused before the usage data has been built.

### What's improved
- Faster asset browser and Tools page on sites with many assets.

## 1.1.3 (2026-09-23)

### What's fixed
- Fixed the timezone and locale formatting of "Last updated" on the Tools page.

### What's improved
- Removed unused code.

## 1.1.2 (2026-09-16)

### What's fixed
- **The Tools page respects the asset permissions per container.** A user with "View asset usage" saw every container's files and where they were used, including containers whose assets they aren't allowed to view. The overview, its container filter and "delete all unused" now only cover containers the user can view in the asset browser.

### What's improved
- The Composer package no longer ships tests, CI workflows and build tooling, cutting the download from roughly 120 KB to 70 KB

## 1.1.1 (2026-09-04)

### What's new
- **The Tools page says when the usage data is due a rebuild.** How long that takes depends on `auto_update`: with it on the index is patched on every save, so the reminder waits 30 days and is only about what fires no event, such as files put on the disk directly. With it off nothing updates the index in between, so it waits 7. Both numbers live in `rebuild_reminder_days`, and either at 0 turns the reminder off.

### What's fixed
- **Nothing can be deleted before the first build.** Without usage data every asset looked unreferenced, so the Tools page offered deleting and put a count on "delete all unused" covering the whole library. The delete endpoints refused, but only after the fact. Assets are now blocked one by one with the reason, and the unused count is 0 until there is data behind it.
- A user with neither a name nor an email no longer takes down the whole scan.
- An update script adds `rebuild_reminder_days` to a published config. The addon falls back to its own defaults without it, so this is about the file showing everything there is to configure.
- Console output is English throughout. A few messages were reaching for a translation key meant for the Control Panel, so `asset-usage:unused` mixed the site's language into an otherwise English report.

## 1.1.0 (2026-09-04)

### What's new
- **Cascade, addon settings and blueprint defaults are scanned.** An asset can be referenced without ever being saved onto a single entry: in a collection's or taxonomy's cascade (`inject`), in what an addon saves under `resources/addons/`, or as a field's `default` in a blueprint or fieldset. All four are now indexed and kept in sync, so assets referenced that way are no longer reported as unused.
- `asset-usage:doctor` lists the content types being scanned and warns about any your published config doesn't mention.
- The Tools page and `asset-usage:unused` now say what an "unused" verdict does not cover (templates, Glide URLs, and data an addon keeps in its own store), so the caveat is where you act on the list, not only in the README.

### Upgrading
`scanned_types` gained `collection_cascades`, `taxonomy_cascades`, `addon_settings` and `blueprints`. Laravel merges that config key as a whole, so a config you published earlier would leave the new sources switched off. An update script adds the four keys to your published config on `composer update`. Only the ones that are missing; nothing else in the file is touched. Set any of them to `false` if you'd rather leave that source out, then refresh the usage data with `php please asset-usage:index`.

If the script can't find the `scanned_types` array (a config rewritten by hand), it says so and leaves the file alone; `php please asset-usage:doctor` names the keys to add.

## 1.0.1 (2026-08-13)

### What's fixed
- Publishing the config wrote the file to `config/asset-usage.php` as well as `config/statamic/asset-usage.php`. Only the latter is read; the stray copy is safe to delete.

## 1.0.0 (2026-08-13)

First release.

- **"Used in" panel in the asset editor**: every entry, global set, taxonomy term, navigation, user, asset and form submission that references the asset, grouped by site.
- **A usage column and a Used / Unused filter** in the asset browser.
- **An overview under Tools**: filter by container, site, usage and path, sort by name or usage count, expand a row to see where an asset is used, and delete unused assets one by one, per selection, or all of them at once.
- **Reference detection** for every format Statamic understands, plus plain asset URLs typed into text fields (`scan_urls`), anywhere in your content including nested Grid, Replicator, Group and Bard data.
- **Incremental updates** on content saves and deletes, so the usage data stays accurate without a manual rebuild.
- **Out-of-date detection**: changing the containers, `scanned_types`, `scan_urls` or `include_working_copies` marks the usage data stale, and while it is, deleting is blocked.
- **Commands**: `php please asset-usage:index`, `asset-usage:unused` (with `--delete`) and `asset-usage:doctor`.
- **Config** for the asset containers to cover, the content types to scan, plain-URL scanning, working copies, where the CP shows usage, `ignore` patterns and a minimum age before an asset can be reported as unused.
