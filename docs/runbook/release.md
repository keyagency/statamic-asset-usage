# Release

Compiled assets are not committed. Pushing a `v*` tag triggers the release workflow, which builds the assets and attaches a `dist.tar.gz` to the GitHub release. Consuming projects download it automatically on `composer install` via `pixelfear/composer-dist-plugin` (see `extra.download-dist` in `composer.json`).

## Steps

1. The update scripts of this release answer to the version you are about to tag: compare `isUpdatingTo()` in `src/UpdateScripts/` with the heading in `CHANGELOG.md`.
2. Put the date in that heading: `## 1.5.1 (2026-10-14)`. The section becomes the notes of the GitHub release.
3. Run the checks: the [tests](../testing.md), `vendor/bin/pint --test` and `npm run build`.
4. Run the marketplace review and fix what it requires.
5. Commit as `Release 1.5.1: …`, push `main` and wait until the Tests workflow is green.
6. Tag and push the tag: `git tag v1.5.1 && git push origin v1.5.1`.
7. Check the result: `gh release view v1.5.1` has to list `dist.tar.gz`. Without that file a site gets no Control Panel assets.

**A git tag always starts with `v`**: `git tag v1.5.1`, never `git tag 1.5.1`. `.github/workflows/release.yml` only runs for tags matching `v*`, and it is what builds the CP assets (`resources/dist` is not in git) and creates the GitHub release with `dist.tar.gz` and the CHANGELOG section as notes; a tag without the `v` gets neither. Only the tag has the `v`: the CHANGELOG heading, the commit message (`Release 1.5.1: …`) and `isUpdatingTo('1.5.1')` use the bare number.

## When something goes wrong

| What | Do this |
|---|---|
| The tag has no release | Look at the Release workflow. A tag without `v` starts nothing: push the right tag as well. |
| The workflow failed halfway | Run it again from the Actions tab (`gh run rerun <id>`). |
| The release has a bug | Fix it in a new patch release. Leave the tag where it is: sites have its commit in their `composer.lock`. |
| A site has to go back | `composer require keyagency/statamic-asset-usage:1.7.3` in that site, then `php please asset-usage:index`. The published config can keep its newer keys. |
