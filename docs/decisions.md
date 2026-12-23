# Decisions

Documented in the README as well; don't "fix" them without a reason:

- A bare path present in two enabled containers counts as used in **both**. Over-reporting beats deleting a file that was in use.
- Glide URLs (`/img/asset/…`), file names a template puts together itself and folders shown by the `assets` tag are out of scope.
- The index is never built implicitly during a page render. Not-indexed and unused are shown as different states on purpose.
- On a fresh install the first content save builds the whole index (`ItemUsageUpdater::update()`). Don't "optimise" that into recording only the saved item: an index holding one item makes every other asset look unused, and so deletable.
