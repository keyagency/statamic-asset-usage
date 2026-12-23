# Troubleshooting

Start with `php please asset-usage:doctor` on the server. It shows the state of the usage data and the last runs, the queue connection, what each container holds, the image driver, pngquant and the trash. The Log page or `php please asset-usage:log` shows what was compressed and deleted.

## Usage data

| What you see | Cause | Do this |
|---|---|---|
| "The last check did not finish. It never started." | No queue worker runs | Start a worker, or run `php please asset-usage:index` |
| "It stopped halfway without an error" | Out of memory or time. A run without a sign of life for 15 minutes counts as stopped | Run `php please asset-usage:index` to see the error |
| "The usage data is out of date" | An update or a changed setting | Refresh the usage data |
| An asset that is used shows as unused | Content came in without Statamic noticing (a deploy, an import), or the reference is one of the [limitations](../../README.md#limitations) | Refresh the usage data. Protect files that cannot be detected with `ignore` |
| Nothing of a content type counts | A published config without that type leaves it off | `doctor` names the missing keys of `scanned_types` |
| Files on the disk are missing from the list | On the Eloquent driver they are not in the database | `php please eloquent:import-assets` |

## Deleting and restoring

| What you see | Cause | Do this |
|---|---|---|
| "Files are being deleted or restored right now" | Another deletion, merge or restore is running, or one died halfway | Try again. The lock frees itself after five minutes |
| A duplicate was not deleted | It is still used in a place Statamic does not change, such as a navigation or a template | Change that place by hand and refresh the usage data |
| A file cannot be restored | Its path is taken, its container is gone or `trash_days` has passed | Rename the other file, or enable the container again |

## Compression and PDF

| What you see | Cause | Do this |
|---|---|---|
| An image is "Too large" | GD needs more memory than `memory_limit` allows | Raise `memory_limit`, or set Glide to the Imagick driver |
| PNGs hardly get smaller | pngquant is missing, or the web server does not find it | Install it, or set `compression.pngquant_binary` |
| "Compression settings changed" keeps coming back | The web server and the command line do not see the same pngquant or image driver | Compare the Tools page with `doctor`, and set `pngquant_binary` |
| The PDF cannot be created | Not enough memory or time for this many assets | Narrow the list down with the filters |

## Control Panel

| What you see | Cause | Do this |
|---|---|---|
| The pages stay empty or old after an update | The published assets are old | `php artisan vendor:publish --tag=asset-usage --force` |
| A change in a `.vue` file does nothing | It was not built and published | [local.md](local.md#frontend-changes-need-publishing) |
