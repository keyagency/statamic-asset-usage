# Testing

```bash
vendor/bin/phpunit                      # run all tests
vendor/bin/phpunit --filter testName    # run a single test
vendor/bin/phpunit tests/Unit/ReferenceExtractorTest.php
vendor/bin/pint --test                  # check code style (CI gate)
```

New behaviour needs a test. Use PHP 8.2 to 8.5: on 8.6 a deprecation in Laravel 12 itself makes one test fail.

## Set-up

Tests run on an in-memory sqlite via Orchestra Testbench + `Statamic\Testing\AddonTestCase`. `TestCase` turns Statamic Pro on because the permission tests need more than one user.

Blueprints, fieldsets and addon settings are written to real files under `resource_path()`, which Testbench does not reset between tests, so `TestCase::setUp()` deletes `resources/{addons,blueprints,fieldsets}` and `resources/users/groups.yaml`. Don't drop that: a blueprint left behind by one test silently replaces another test's, and the failure surfaces somewhere unrelated. `makeBlueprint()` and `fakeAddon()` are the helpers for creating them; `fakeAddon()` registers an addon through the `Manifest` because `Addon::all()` is memoised. Saving any item without an index builds one, and that includes the user `superUser()` saves, so a test about the state before the first build has to delete the index after its setup (`ToolsPageTest::superUserWithoutIndex()`). Note that `entryBlueprints()` is blinked per collection, so create a blueprint before the first entry that would resolve it. CI runs PHPUnit on PHP 8.2–8.5 (plus a `--prefer-lowest` job and one on Statamic 6.0.0) and Pint once against current Pint. Composer refuses versions with security advisories, so the lowest job lands on the oldest Statamic without one; the 6.0.0 job lifts that for the packages it needs, in that job only.

## Compression

- Imagick-only tests skip when the extension is missing, and so does the pngquant one without the binary. `vendor/bin/phpunit` runs on whichever `php` is first in the PATH, which may not be the one with Imagick.
- CI's PHP 8.2 jobs resolve Intervention v3 with Glide 3.x; the newer PHP versions get v4. Compression tests have to pass on both: build a manager through `CompressorTest::manager()` (`usingDriver()` is v4 only, v3 has `withDriver()`), and fake a failing decode with `tests/Support/FailingDriver` rather than a subclass of `ImageManager`, which is final in v3. Glide 3.x doesn't accept the array form of the driver config at all. A local passing run on v4 says nothing about v3: to check, copy the repo, run `composer config platform.php 8.2.34 && composer update` in the copy (`--prefer-lowest` for the lowest job) and run the tests there.
