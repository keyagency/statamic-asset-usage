# Running it locally

## In a Statamic site

To run your working copy inside a Statamic site, add it there as a Composer path repository. From that site's root:

``` bash
composer config repositories.asset-usage path ../../Projects/statamic-asset-usage
composer require keyagency/statamic-asset-usage:@dev
```

The path is relative to that site's `composer.json`; an absolute path works too. `:@dev` is required, because Composer versions a path repository as `dev-main`. The folder is symlinked, so PHP changes are live without reinstalling.

Composer will warn that it could not download `dist.tar.gz` for `dev-main`. That is expected on a branch install and harmless: the dist plugin tolerates it and keeps your local `resources/dist`.

The site keeps its own published `config/statamic/asset-usage.php`, and Laravel merges `scanned_types` as a whole, so a config published before you added a scanned type leaves that type switched off, and nothing of it is scanned. `php please asset-usage:doctor` names the keys a site's config is missing.

## Frontend changes need publishing

Anything under `resources/js` or `resources/css`, every `.vue` file included, is compiled into `resources/dist`, and the site serves its **own copy** from `public/vendor/`. Editing a `.vue` file therefore changes nothing you can see until both steps have run. This catches everyone; if a Control Panel change seems to do nothing, this is why.

Either work against the dev server, in this repo:

``` bash
npm run dev
```

That writes a hot file the site loads from, so changes are live without rebuilding or publishing.

Or build and publish, which is what you need for anything you want to keep:

``` bash
npm run build                                       # in this repo
php please vendor:publish --tag=asset-usage --force  # in the site
```

Repeat both after every frontend change. Publishing copies files, it does not symlink.

Two things about that command are easy to get wrong:

- The tag is the addon's **slug** (`asset-usage`), while the files land in `public/vendor/`**`statamic-asset-usage`**`/`, which is the **package name**. They differ for this addon. `--tag=statamic-asset-usage` silently publishes nothing.
- `--force` is required. Without it `vendor:publish` skips files that already exist, so you keep looking at the previous build.

Published builds are hashed and accumulate, so old `cp-*.js` and `cp-*.css` files stay behind. Harmless, but `public/vendor/statamic-asset-usage/build/assets` can be emptied and republished whenever it gets noisy.
