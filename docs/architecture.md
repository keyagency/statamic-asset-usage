# Architecture

The addon has two pipelines. Content is read through Statamic's repositories, never from `content/`; only the site's own templates are read from the disk.

- **Usage:** extract → index → display. Which assets does the content refer to? See [concepts/usage-index.md](concepts/usage-index.md).
- **Compression:** analyse → preview → replace. Which images can get smaller? See [concepts/compression.md](concepts/compression.md).

Duplicates and Missing files read files and content themselves, a few seconds per request, driven by their page.

## Where things are

| Folder | What | Document |
|---|---|---|
| `src/Usage/` | Finding, storing and checking usages | [usage-index.md](concepts/usage-index.md) |
| `src/Trash/`, `src/Actions/`, `src/Support/FileLock.php` | Deleting, the trash and restoring | [deleting.md](concepts/deleting.md) |
| `src/Duplicates/` | Files with the same contents | [duplicates.md](concepts/duplicates.md) |
| `src/Missing/` | References to files that do not exist | [missing-files.md](concepts/missing-files.md) |
| `src/Compression/` | Analysing, compressing and restoring images | [compression.md](concepts/compression.md) |
| `src/Log/` | What was compressed and deleted | [log.md](concepts/log.md) |
| `src/Export/`, `resources/views/` | The PDF | [pdf-export.md](concepts/pdf-export.md) |
| `src/Jobs/`, `src/Support/Run.php`, `src/Support/Runs.php` | Long runs in the background | [runs.md](concepts/runs.md) |
| `src/Fieldtypes/`, `src/Query/`, `src/Listeners/InjectUsageField.php` | The panel, the column and the filter in the asset browser | [asset-field.md](concepts/asset-field.md) |
| `src/Widgets/` | The dashboard widget | [dashboard-widget.md](concepts/dashboard-widget.md) |
| `src/Support/AltText.php` | Alt texts | [alt-texts.md](concepts/alt-texts.md) |
| `src/Support/Settings.php`, `src/UpdateScripts/`, `config/` | Settings | [settings.md](concepts/settings.md) |
| `src/Http/Controllers/`, `routes/cp.php` | The Control Panel pages | [endpoints.md](endpoints.md) |
| `src/Console/Commands/` | The commands | [README](../README.md#commands) |
| `resources/js/`, `resources/css/` | The Vue pages and components | [frontend.md](concepts/frontend.md) |
| `lang/` | The texts in six languages | [CONTRIBUTING](../CONTRIBUTING.md#conventions) |

## What is stored

Everything is in `storage/statamic/asset-usage/` of the site, outside the content and outside git.

| File or folder | What | If it is lost |
|---|---|---|
| `index.json` | The usage index | A refresh builds it again |
| `index-run.json`, `analysis-run.json` | The progress of a run | Nothing |
| `compression.json` | The results of the analysis | A new analysis makes them again |
| `duplicates.json` | A hash per file | The Duplicates page reads the files again |
| `previews/`, `thumbnails/` | Compressed previews, and thumbnails for the PDF | They are made again |
| `asset-log.jsonl` | The log | Gone, and files in the trash can no longer be restored from the Log |
| `originals/` | Originals of compressed images | They can no longer be restored |
| `trash/` | Deleted files | They can no longer be restored |

The last three hold data that exists nowhere else.
