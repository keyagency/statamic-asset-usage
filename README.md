# Asset Usage

[![Statamic Marketplace](https://img.shields.io/badge/Statamic-Marketplace-orange.svg)](https://statamic.com/addons/key-agency/asset-usage)
[![Latest Version](https://img.shields.io/github/v/release/keyagency/statamic-asset-usage?label=version&color=blue)](https://github.com/keyagency/statamic-asset-usage/releases)
[![Tests](https://github.com/keyagency/statamic-asset-usage/actions/workflows/tests.yml/badge.svg)](https://github.com/keyagency/statamic-asset-usage/actions/workflows/tests.yml)

Asset Usage is a Statamic 6 Control Panel addon that shows where each asset is used, finds unused, duplicate and missing files, and compresses images that are larger than necessary.

## Features

- **Used in panel** in the asset editor, listing every item that references the asset, grouped by site.
- **Used column and filter** in the asset browser.
- **Overview** under Tools, with filters for container, site, usage and path, and deletion of unused assets.
- **Alt texts**: a filter for used images without one, with a field to fill it in from the list.
- **Duplicates**: files with the same contents, reduced to one, with their references moved along.
- **Missing files**: content and templates that refer to a file that does not exist.
- **Image compression** with a before and after comparison. The original is kept and can be restored.
- **Log** of every compression and deletion, including the user who performed it.
- **PDF export** of the current list, with thumbnails.
- **Dashboard widget** with the number of unused assets, the images that can get smaller and the space freed. Add `'asset_usage'` to `widgets` in `config/statamic/cp.php`.
- **Commands** for reporting, deleting and compressing from the command line.
- **Translations** in English, Dutch, German, French, Spanish and Italian.

Content is read through Statamic's repositories, so the addon works on flat-file sites and on sites using the [Eloquent driver](https://statamic.dev/knowledge-base/tips/storing-content-in-a-database).

## Installation

```bash
composer require keyagency/statamic-asset-usage
php please asset-usage:index
```

The second command builds the usage index from existing content. If it is skipped, the first content save builds the index instead. From then on, the index is updated whenever content is saved or deleted.

Optional:

- [pngquant](https://pngquant.org) on the server, for image compression. Without it, PNGs are only resized and saved losslessly.
- Laravel's scheduler, which deletes kept originals after `keep_originals_days` and files in the trash after `trash_days`.

## What counts as used

Every reference format Statamic uses is recognised, including references nested in Grid, Replicator, Group and Bard fields:

| Where | Format |
|---|---|
| Assets fields | `img/photo.jpg` |
| Link fields, Bard images and links | `asset::main::img/photo.jpg` |
| Markdown and Bard HTML | `statamic://asset::main::img/photo.jpg` |
| Text fields (`scan_urls`) | `/assets/img/photo.jpg` or the full URL |
| Templates, styles and scripts | any of these, `assets/img/photo.jpg` and `main::img/photo.jpg` |

Scanned are entries (including unpublished working copies), globals, taxonomy terms, navigations, users and user groups, other assets, form submissions, collection and taxonomy cascades, addon settings, and blueprints and fieldsets (default values, images on field options and set previews).

The site's own templates, styles and scripts are scanned as well, in the folders listed in `template_paths` (default `resources`). Changes to them show up after the next refresh; a deletion always reads them again first.

On a multisite, an asset counts as unused only when no site uses it.

### Limitations

- A file name that a template puts together itself, such as `/assets/{{ slug }}.jpg`, and files shown through a whole folder are not detected. Protect those files with the `ignore` setting.
- PHP classes are only read when their folder is listed in `template_paths`.
- Glide URLs (`/img/asset/…`) are not detected.
- Data an addon keeps in its own files or database tables is not scanned.
- A path that exists in two containers counts as used in both.

## Alt texts

The filter "Used without alt text" on the Overview lists used images without an alt text, in containers whose blueprint has a text field with the handle `alt`. The text can be filled in from the list, or the image can be marked as decorative. This requires Statamic's permission to edit assets in the container.

## Duplicates

The Duplicates page lists files with the same contents within one container. References to the other files are moved to the file that is kept, and the other files go to the [trash](#trash). A file that is still used afterwards, for example in a navigation, a template or a plain URL, is not deleted. Links from outside the site to a deleted file stop working.

This requires the Delete duplicate files permission and Statamic's delete permission for the container. The `ignore` and `minimum_age_in_days` settings apply here as well.

## Missing files

The Missing files page lists references to files that do not exist, with the place of each reference and any file elsewhere that has the same name. Nothing is changed. Assets fields inside the fieldtype of another addon and paths that a template puts together itself are not checked.

## Usage index

Usage is stored in `storage/statamic/asset-usage/index.json` and updated by a queued listener. On a queue other than `sync`, a worker must be running. Alternatively, set `auto_update` to `false` and rebuild the index on a schedule.

The index is never built during a page load. Until it exists, assets are shown as not checked rather than unused. When a setting the index depends on changes, it is marked out of date. In both cases nothing can be deleted from the Tools page or with the command until the index is rebuilt.

## Deleting assets

Unused assets can be deleted from the Tools page or with `asset-usage:unused --delete`. On the Tools page this requires the Delete unused assets permission and Statamic's delete permission for the container. In both cases an asset is only deleted when:

- the usage index exists and is up to date;
- the asset has no usages;
- the asset does not match an `ignore` pattern and is older than `minimum_age_in_days`.

The content is read again right before a deletion. An asset that turns out to be in use, for example after a deploy or an import, is skipped.

### Trash

Files deleted from the Tools page or with the command are kept in `storage/statamic/asset-usage/trash` for `trash_days` (30 by default). Until then they can be restored from the Log, including alt text and focal point. Restoring requires the View log permission, either the Delete unused assets or the Delete duplicate files permission, and Statamic's upload permission for the container.

### Assets in use

Deleting an asset in Statamic's own asset browser shows where it is still used. Set `assets_in_use` to `block` to refuse the deletion, or to `allow` for Statamic's own behaviour. These deletions do not go through the trash.

## Image compression

Images are analysed after upload, or on request from the Compression page or with `asset-usage:analyze`. An image that would get smaller gets a View compression button, which opens a before and after comparison. Compress all and Compress selected handle several images at once, without the comparison.

Compressing scales the image down to `max_dimension` and saves it again in the same format, at the same path, so existing references keep working. JPG and WebP are re-encoded at the configured quality, PNGs go through pngquant when it is installed. The original is kept for `keep_originals_days` and can be restored. A compressed image is not offered again.

Compression uses the image driver configured for Glide. GIF, SVG and animated images are skipped.

## Log

The Log page lists every compression and every deleted asset in the enabled containers, with the user, the file size and whether the asset was still in use. Deletions are logged wherever they happen, including Statamic's own asset browser.

## Commands

| Command | Description |
|---|---|
| `asset-usage:index` | Rebuilds the usage index. |
| `asset-usage:unused` | Lists unused assets. Deletes them with `--delete`. |
| `asset-usage:analyze` | Analyses which images can be compressed. |
| `asset-usage:compress` | Compresses every image that can get smaller. |
| `asset-usage:prune-originals` | Deletes originals older than `keep_originals_days`. Runs daily through the scheduler. |
| `asset-usage:prune-trash` | Deletes files from the trash older than `trash_days`. Runs daily through the scheduler. Empties it with `--all`. |
| `asset-usage:log` | Prints the log. |
| `asset-usage:doctor` | Shows what the addon detects, for troubleshooting. |

Run a command with `php please`, and add `--help` for its options.

## Configuration

```bash
php artisan vendor:publish --tag=asset-usage-config
```

Every option is described in `config/statamic/asset-usage.php`.

## Permissions

| Permission | Grants access to |
|---|---|
| View asset usage | The Overview, Duplicates and Missing files pages and the dashboard widget. |
| Delete unused assets | Deleting unused assets from the Tools page and restoring from the trash. |
| Delete duplicate files | Deleting duplicates, which also changes the references in content, and restoring from the trash. |
| Compress images | The Compression page, compressing and restoring. Also requires Statamic's edit and upload permissions for the container. |
| View log | The Log page. |

The Used in panel and the browser column follow Statamic's asset permissions. The Tools pages only show containers the user can view. Commands do not check permissions.

## Support

Found a bug or missing a feature? [Open an issue on GitHub](https://github.com/keyagency/statamic-asset-usage/issues). [CONTRIBUTING.md](https://github.com/keyagency/statamic-asset-usage/blob/main/CONTRIBUTING.md) lists what to include.

## License

Proprietary. © Key Agency.
