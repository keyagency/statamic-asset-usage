# Endpoints

The Control Panel routes of the addon, all below `/cp/asset-usage` and only for signed-in users. They serve the addon's own pages: they are no public API and can change in any release. The addon has no routes on the front end.

Next to the permission named here, endpoints that list or change assets leave out the containers that are not enabled for the addon or that the user cannot view.

<!-- AUTO-GENERATED from routes/cp.php -->
| Method | Path | Handled by | What it does | Permission |
|---|---|---|---|---|
| GET | `/` | `Closure` | Redirects to the Overview. | none |
| PATCH | `alt` | `AltTextController::update` | Saves an alt text or marks an image as decorative. | View asset usage, Statamic's `edit` |
| GET | `assets` | `AssetUsageController::assets` | The rows of the Overview or the Compression page, filtered and sorted. | View asset usage |
| DELETE | `assets` | `AssetUsageController::destroy` | Deletes the given assets, each checked again first. | Delete unused assets, Statamic's `delete` |
| GET | `compress` | `AssetUsageController::compressionPage` | The Compression page. | View asset usage, Compress images |
| POST | `compress` | `CompressionController::store` | Replaces the file with the preview. | Compress images, Statamic's `reupload` |
| GET | `compress/all` | `AssetUsageController::compressible` | The ids that "Compress all" goes through. | Compress images |
| POST | `compress/analyze` | `CompressionController::analyze` | Starts a full analysis. | Compress images |
| POST | `compress/analyze/stop` | `CompressionController::stop` | Stops the analysis. | Compress images |
| POST | `compress/batch` | `CompressionController::batch` | Compresses a few images of a run. | Compress images, Statamic's `reupload` |
| GET | `compress/compare` | `CompressionController::show` | The before and after page. | Compress images, Statamic's `reupload` |
| GET | `compress/image` | `CompressionController::image` | The image before or after. | Compress images, Statamic's `reupload` |
| POST | `compress/preview` | `CompressionController::preview` | Makes the preview that page shows. | Compress images, Statamic's `reupload` |
| POST | `compress/restore` | `CompressionController::restore` | Puts the original back. | Compress images, Statamic's `reupload` |
| GET | `compress/status` | `CompressionController::status` | The state of the analysis. | View asset usage |
| GET | `duplicates` | `DuplicatesController::index` | The Duplicates page. | View asset usage |
| GET | `duplicates/list` | `DuplicatesController::list` | The groups of files with the same contents. | View asset usage |
| POST | `duplicates/merge` | `DuplicatesController::merge` | Moves the references of one copy and deletes it. | Delete duplicate files, Statamic's `delete` |
| POST | `duplicates/scan` | `DuplicatesController::scan` | Reads files for a few seconds. | View asset usage |
| GET | `export` | `ExportController::download` | One part of the PDF. | View asset usage (Compress images for the Compression page) |
| GET | `export/thumbnails` | `ExportController::thumbnails` | The images that have no thumbnail yet, and the number of parts. | View asset usage (Compress images for the Compression page) |
| POST | `export/thumbnails` | `ExportController::makeThumbnails` | Makes a few thumbnails. | View asset usage |
| GET | `log` | `LogController::index` | The Log page. | View log |
| POST | `log/restore` | `LogController::restore` | Restores a file from the trash. | View log, Delete unused assets or Delete duplicate files, Statamic's `store` |
| GET | `missing` | `MissingFilesController::index` | The Missing files page. | View asset usage |
| POST | `missing/scan` | `MissingFilesController::scan` | Reads content for a few seconds and says where the next request starts. | View asset usage |
| GET | `overview` | `AssetUsageController::index` | The Overview page. | View asset usage |
| POST | `rebuild` | `AssetUsageController::rebuild` | Starts an index build. | View asset usage |
| GET | `status` | `AssetUsageController::status` | The state of the index and its build. | View asset usage |
| POST | `stop` | `AssetUsageController::stop` | Stops the index build. | View asset usage |
| GET | `summary` | `AssetUsageController::summary` | The numbers of the dashboard widget. | View asset usage |
| DELETE | `unused` | `AssetUsageController::destroyUnused` | Deletes every unused asset the filters match. | Delete unused assets, Statamic's `delete` |
<!-- /AUTO-GENERATED -->
