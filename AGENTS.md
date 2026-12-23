# AGENTS.md

This file provides guidance to AI coding tools when working with code in this repository.

## What this is

A Statamic 6 Control Panel addon (`keyagency/statamic-asset-usage`) that shows where every asset is used and which assets nothing references. PHP 8.2+, single free edition. Content is read through Statamic's repositories, never by scanning `content/`, which is what makes it work on eloquent-driver sites. Don't replace that with filesystem reads. Only the site's own templates are read from the disk.

## Commands

```bash
vendor/bin/phpunit                      # run all tests
vendor/bin/phpunit --filter testName    # run a single test
vendor/bin/phpunit tests/Unit/ReferenceExtractorTest.php
vendor/bin/pint                         # apply code style (laravel preset)
vendor/bin/pint --test                  # check code style (CI gate)
npm run build                           # build CP assets (vite → resources/dist)
npm run dev                             # vite dev server
```

## Documentation

**Read the document of a part before you change that part.** It says why the code is the way it is and what broke before. The index is `docs/README.md`; `docs/architecture.md` says which folder belongs to which document.

| When you work on | Read |
|---|---|
| Finding references, the index, what may be deleted | `docs/concepts/usage-index.md` |
| Deleting, the trash, restoring, Statamic's Delete action | `docs/concepts/deleting.md` |
| Duplicates | `docs/concepts/duplicates.md` |
| Missing files | `docs/concepts/missing-files.md` |
| Index builds and analyses in the background | `docs/concepts/runs.md` |
| Alt texts | `docs/concepts/alt-texts.md` |
| Compression, originals | `docs/concepts/compression.md` |
| The log | `docs/concepts/log.md` |
| The PDF, thumbnails, filters in the URL | `docs/concepts/pdf-export.md` |
| The panel in the asset editor, the column in the asset browser | `docs/concepts/asset-field.md` |
| The dashboard widget | `docs/concepts/dashboard-widget.md` |
| Anything in `resources/js` or `resources/css` | `docs/concepts/frontend.md` |
| Settings, scanned types, update scripts | `docs/concepts/settings.md` |
| Routes and permissions | `docs/endpoints.md` |
| Tests | `docs/testing.md` |
| Something that looks wrong but may be on purpose | `docs/decisions.md` |
| A release | `docs/runbook/release.md` |

- Update the document in the same change as the code. A document describes how things are now, in one file per part; this file keeps only what always applies.
- `docs/` is public and in English. It is left out of the package customers download (`.gitattributes`).

## Rules that must hold

The reasons are in the documents above.

- Content is read through Statamic's repositories, never from `content/`. Which assets exist comes from `$container->queryAssets()`, never from `$container->files()`.
- Changing what counts as a reference means raising `IndexStore::VERSION`.
- Whether an asset is used is decided by `isUsed()` or `countFor()`, never by counting the listed usages, which are capped. Without usage data nothing counts as unused.
- Every deletion goes through `Usage\Unused`, reads the content again (`Usage\FreshUsages`) and deletes with `Trash\Trash::delete()`, inside `Support\FileLock`.
- A file is only ever replaced through `$asset->reupload()`, never by writing to the disk.
- The injected `asset_usage` field stays `visibility: computed`, which keeps it out of the saved data.
- Image managers come from `ImageManagers::glide()`, after `Requirements::available()`. Compression works with Intervention v3 and v4.
- The PDF lists exactly what the list does: both use `Concerns\ListsAssets`.
- The index is never built during a page render, and a changed setting that affects what gets indexed belongs in `IndexStore::settingsMeta()`.
- Text that users control never goes through `v-html`, and into a toast only through `toastText()`.
- `AssetUsage.vue` stays under 800 lines.

## Conventions

- **Before every commit, run the marketplace review** (`.agents/skills/marketplace-review/SKILL.md`) on the working tree and report its findings first. Commit only once the user has seen them, with every required change fixed or explicitly accepted by the user.
- The marketplace screenshots (8 images, 1200 x 800, framed on #214FF0) are made with `.agents/skills/marketplace-screenshots/SKILL.md`, which holds the test site, the shot list, the capture settings, the frame script and what may not appear in a shot. Like the review skill, it is kept outside git.
- The addon supports every Statamic 6 release, whatever version is installed here. Check that a class, method or CP behaviour exists in 6.0.0 before relying on it, and make the code work both ways where a later version differs.
- Namespace `KeyAgency\AssetUsage\` → `src/`. Config is read through `Support\Settings`, not through `config()` calls scattered around.
- Long-running commands show a progress bar (`Console\Commands\Concerns\BuildsIndexWithProgress` for an index build). Bars go to stderr and are left out with `--json`, so a script reads only the data.
- Console output is English, always, and written as literals in the command. It goes into bug reports, where `asset-usage:doctor` in the reporter's language helps nobody, and Statamic's own `please` commands are English too. Don't reach for a `messages.*` key in a command just because one happens to exist for the CP; `Unused::blocker()` takes a `$locale` for exactly this, and the commands pass `'en'`. `the_commands_stay_english_on_a_site_that_is_not` guards it.
- Everything else user-facing lives in `lang/{en,nl,de,fr,es,it}/messages.php`. Add keys to every locale, don't inline literals; `TranslationsTest` checks each one against English for keys, plural segments and placeholders. Related strings are grouped under their own array key (`permissions`, `nav`, `index`, `filters`, `columns`, `alt`, `compress`, `duplicates`, `missing`, `log`, `export`, `widget`, `delete`, `item_type`, `errors`) rather than prefixed; singletons stay at the top level. Statamic flattens the file with `Arr::dot()` for the JS side, so `__('asset-usage::messages.errors.asset_missing')` works the same in Vue as in PHP.
- Every new config key gets an update script whose `isUpdatingTo()` version is the version you tag, or it never runs. A config key makes the release a minor one.
- A git tag always starts with `v` (`git tag v1.5.1`); the CHANGELOG heading and the commit message (`Release 1.5.1: …`) use the bare number.
- Comments use `/** */` for multi-line, and only where something needs explaining.
