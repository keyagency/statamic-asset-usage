# Contributing

Asset Usage is a Key Agency Statamic addon. The source lives on GitHub so you can report issues, follow development and propose focused fixes. It is not an open-source project you are free to fork and redistribute.

## Reporting bugs & requesting features

[Open an issue](https://github.com/keyagency/statamic-asset-usage/issues) with:

- what you did, what you expected, and what happened instead
- your Statamic and PHP versions, and whether the site runs on flat-file (Stache) or the Eloquent driver
- for detection problems: how the asset is referenced (asset field, Bard, Markdown, a plain URL…) and a small example of the field data
- whether the usage index was current, which the Tools page says, and `php please asset-usage:index` rebuilds it
- for missing or miscounted assets: the output of `php please asset-usage:doctor`
- for compression problems: the file type and size of the image, and the output of `php please asset-usage:doctor`, which names the image driver Glide uses and whether pngquant is installed
- for a PDF that fails: how many assets the filters match, and the PHP `memory_limit`

Please don't paste production content or credentials. A minimal reproduction is enough.

Small, well-scoped pull requests for bugs are welcome. For anything larger, open an issue first so we can agree on the approach before you invest time.

## Development

You need PHP 8.2 to 8.5, Composer and Node.

``` bash
composer install
npm install
npm run build
```

<!-- AUTO-GENERATED from package.json and composer.json -->
| Command | Description |
|---|---|
| `npm run dev` | Starts the Vite dev server for the Control Panel assets |
| `npm run build` | Builds the Control Panel assets into `resources/dist` |
| `vendor/bin/phpunit` | Runs the tests |
| `vendor/bin/pint` | Applies the code style |
| `vendor/bin/pint --test` | Checks the code style, as CI does |
<!-- /AUTO-GENERATED -->

- [docs/runbook/local.md](docs/runbook/local.md): running your working copy in a Statamic site. Frontend changes have to be built and published before you see them.
- [docs/testing.md](docs/testing.md): the tests, and how to run them against older versions.
- [docs/README.md](docs/README.md): all documentation, with one document per part of the addon.

## Conventions

- Console output is English, always, written as literals in the command itself. It ends up in bug reports, and a diagnostic in the reporter's language is harder to read, not easier.
- Other user-facing strings live in `lang/{locale}/messages.php` (English, Dutch, German, French, Spanish and Italian). Add keys to every locale and don't inline literals. `TranslationsTest` fails when a locale is missing a key, a plural segment or a placeholder. Related strings are grouped under their own array key (`index`, `filters`, `columns`, `delete`, `compress`, `log`, `export`, `nav`, `errors`, …) rather than prefixed.
- Config is read through `Support\Settings`, not scattered `config()` calls.
- Statamic's toasts render their message as HTML before 6.44.3 and as plain text since. Text users control, such as a file path or a message from the server, goes through `toastText()` from `resources/js/support/formatting.js` before it reaches `$toast`, which shows it as text in every version.
- The addon supports every Statamic 6 release. Check that what you use exists in 6.0.0, and handle both where a later version differs.
- Statamic's own Tailwind utilities outrank the addon's, so a responsive variant can't override a base class core also ships: `flex` with `@xl:block` stays `flex`. Give each property one class per state instead, such as `@max-xl/widget:text-lg @xl/widget:text-2xl`.
- A new config key needs an update script in `src/UpdateScripts/` that adds it to configs sites have already published. Its `isUpdatingTo()` version has to be the version you tag, or it never runs; [docs/concepts/settings.md](docs/concepts/settings.md) has the details.

Five rules are easy to break; please preserve them:

1. **Content is read through Statamic's repositories, never the filesystem.** That's what makes the addon work on Eloquent-driver sites, which is its reason to exist. The site's own templates are the one exception (`Usage\Templates`), because those are files on every site.
2. **The injected `asset_usage` field stays `visibility: computed`.** That is the only thing keeping it out of every asset's `.meta` file. `UsageFieldTest::updating_an_asset_never_writes_the_field_into_its_data` guards it. The one exception is the asset browser's own listing requests, where it is `read_only` so the column can be sorted; saving an asset never happens in those (`InjectUsageField::sortsHere()`).
3. **Deletion rails live in `Usage\Unused`**, so the Control Panel and the CLI can't disagree about what may be removed. Add new guards there, not in a controller. Right before a deletion the content is read again (`Usage\FreshUsages`), and the file goes through `Trash\Trash::delete()`. In the same way, `Analyzer::compressible()` decides which images "Compress all" and `asset-usage:compress` go through, and `Concerns\ListsAssets` which assets the list and its PDF show.
4. **Which assets exist comes from `$container->queryAssets()`, not `$container->files()`.** On the Eloquent driver that file listing only reports the container root, so every asset in a folder would silently disappear. `ContainerPathsTest` guards it.
5. **A compressed or restored file replaces the asset through `$asset->reupload()`, never by writing to the disk.** That regenerates the meta, clears Glide and fires `AssetReuploaded`, which the git integration commits. A direct write leaves Statamic's cached meta and old Glide renders behind.

## Pull requests

- [ ] It does one thing, and larger changes were discussed in an issue first.
- [ ] New behaviour has a test, and `vendor/bin/phpunit` and `vendor/bin/pint --test` pass.
- [ ] New texts are in all six languages, and a new config key has an update script.
- [ ] It works on Statamic 6.0.0 as well as on the latest version.
- [ ] The document of the part you changed is up to date, and `CHANGELOG.md` has a line when users notice the change.

Releasing is described in [docs/runbook/release.md](docs/runbook/release.md).
