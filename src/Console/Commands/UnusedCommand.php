<?php

namespace KeyAgency\AssetUsage\Console\Commands;

use Illuminate\Console\Command;
use KeyAgency\AssetUsage\Console\Commands\Concerns\BuildsIndexWithProgress;
use KeyAgency\AssetUsage\Log\Source;
use KeyAgency\AssetUsage\Support\Defaults;
use KeyAgency\AssetUsage\Support\FileLock;
use KeyAgency\AssetUsage\Support\FilesBusy;
use KeyAgency\AssetUsage\Support\Settings;
use KeyAgency\AssetUsage\Trash\Trash;
use KeyAgency\AssetUsage\Trash\TrashFailed;
use KeyAgency\AssetUsage\Usage\Containers;
use KeyAgency\AssetUsage\Usage\FreshUsages;
use KeyAgency\AssetUsage\Usage\IndexBuilder;
use KeyAgency\AssetUsage\Usage\IndexStore;
use KeyAgency\AssetUsage\Usage\Unused;
use Statamic\Console\RunsInPlease;
use Statamic\Facades\Asset;
use Statamic\Support\Str;

/**
 * The bars go to stderr and are left out with --json, so the paths are the
 * only output a script reads.
 */
class UnusedCommand extends Command
{
    use BuildsIndexWithProgress, RunsInPlease;

    /** How many are deleted at most before the content is read again and someone else gets a turn. */
    private const BATCH = 100;

    protected $signature = 'statamic:asset-usage:unused
        {--container= : Only look at one asset container}
        {--older-than= : Only list assets last modified more than this many days ago}
        {--ignore=* : Filename patterns to leave out, e.g. "*.pdf" (on top of the config)}
        {--fresh : Rebuild the usage index first}
        {--json : Output the paths as JSON instead of a table}
        {--delete : Delete the listed assets}
        {--force : Delete without asking for confirmation}';

    protected $description = 'List the assets nothing in your content refers to, and optionally delete them';

    public function handle(): int
    {
        if ($this->option('fresh')) {
            $this->rebuildIndex();
        }

        $store = new IndexStore;

        if ($store->isStale()) {
            $this->components->error(
                $store->exists()
                    ? 'The usage data is out of date. Refresh it before deleting anything.'
                    : 'No usage index yet. Run `php please asset-usage:index` first, or pass --fresh.'
            );

            return self::FAILURE;
        }

        if (($container = $this->option('container')) && ! Containers::includes($container)) {
            $this->components->error("The container [{$container}] is not enabled for this addon.");

            return self::FAILURE;
        }

        $unused = Unused::make($store);
        $assets = $this->assets($unused, $container);

        if ($this->option('json')) {
            $this->line(json_encode(array_map(fn ($asset) => $asset->id(), $assets)));

            return self::SUCCESS;
        }

        if ($assets === []) {
            $this->components->info('No unused assets found.');

            return self::SUCCESS;
        }

        $this->table(
            ['Container', 'Path', 'Size', 'Last modified'],
            array_map(fn ($asset) => [
                $asset->container()->handle(),
                $asset->path(),
                Str::fileSizeForHumans($asset->size(), 0),
                $asset->lastModified()->diffForHumans(),
            ], $assets),
        );

        $this->components->info(sprintf('%d unused %s.', count($assets), Str::plural('asset', count($assets))));
        $this->components->warn('"Unused" means no reference was found in the content and templates that get scanned. Files that a template shows through a whole folder, file names it puts together itself, Glide URLs and data an addon keeps in its own store are not visible here, so check those before deleting.');

        if (! $this->option('delete')) {
            return self::SUCCESS;
        }

        return $this->delete($assets, $store);
    }

    private function rebuildIndex(): void
    {
        if ($this->option('json')) {
            (new IndexBuilder(new IndexStore))->build();

            return;
        }

        $this->components->info('Rebuilding the usage index.');
        $this->buildIndexWithProgress();
        $this->newLine();
    }

    /**
     * The unused assets, hydrated and filtered by the command's own options.
     * Loading each one takes a while on a large site, hence the bar.
     *
     * @return \Statamic\Contracts\Assets\Asset[]
     */
    private function assets(Unused $unused, ?string $container): array
    {
        $olderThan = $this->option('older-than') !== null ? (int) $this->option('older-than') : null;
        $patterns = (array) $this->option('ignore');
        $ids = $unused->ids($container);
        $found = [];

        $find = function (string $id) use (&$found) {
            if ($asset = Asset::find($id)) {
                $found[] = $asset;
            }
        };

        if ($this->option('json') || $ids === []) {
            array_walk($ids, $find);
        } else {
            $this->components->info(sprintf('Reading %d %s nothing refers to.', count($ids), Str::plural('asset', count($ids))));
            $this->withProgressBar($ids, $find);
            $this->newLine(2);
        }

        return collect($found)
            /*
             * The config's minimum age is a floor the command can raise but not
             * lower, so a --older-than of 0 can't override it.
             */
            ->reject(fn ($asset) => $unused->isTooNew($asset))
            ->reject(fn ($asset) => $olderThan !== null && $asset->lastModified()->greaterThan(now()->subDays($olderThan)))
            ->reject(fn ($asset) => $this->matchesAny($asset->path(), $patterns))
            ->sortBy(fn ($asset) => $asset->id())
            ->values()
            ->all();
    }

    /**
     * @param  \Statamic\Contracts\Assets\Asset[]  $assets
     */
    private function delete(array $assets, IndexStore $store): int
    {
        $days = Settings::trashDays();
        $question = $days === 0 ? 'Permanently delete these %d files?' : 'Move these %d files to the trash?';

        if (! $this->option('force') && ! $this->confirm(sprintf($question, count($assets)), false)) {
            $this->components->warn('Nothing was deleted.');

            return self::SUCCESS;
        }

        /*
         * Content is read again right before deleting: it can have changed
         * without the index hearing about it, or while the operator was reading
         * the list.
         */
        $this->components->info('Checking the content once more and deleting.');

        $deleted = 0;
        $skipped = [];

        $this->withProgressBar(count($assets), function ($bar) use ($assets, $store, &$deleted, &$skipped) {
            while ($assets) {
                $batch = array_slice($assets, 0, self::BATCH);

                try {
                    $results = FileLock::during(fn () => $this->deleteBatch($batch, $store, $bar));
                } catch (FilesBusy $e) {
                    $results = array_fill(0, count($batch), $e->translated('en'));
                    $bar->advance(count($batch));
                }

                // Reported after the bar, which a warning would break up.
                foreach ($results as $i => $reason) {
                    $reason === null ? $deleted++ : $skipped[] = "{$batch[$i]->id()}: {$reason}";
                }

                $assets = array_slice($assets, count($results));
            }
        });

        $this->newLine(2);

        foreach ($skipped as $message) {
            $this->components->warn($message);
        }

        $this->components->info(sprintf('%d %s deleted.', $deleted, Str::plural('asset', $deleted)));

        if ($deleted && $days !== 0) {
            $this->components->info($days === null
                ? 'They can be restored from the Log in the Control Panel.'
                : "They can be restored from the Log in the Control Panel for {$days} days.");
        }

        return self::SUCCESS;
    }

    /**
     * Files on a remote disk can take long to keep, so this can end before the
     * whole batch is done. It always gets to at least one.
     *
     * @param  \Statamic\Contracts\Assets\Asset[]  $batch
     * @return array<int, string|null> for each asset it got to, why it is still there, or null when it is gone
     */
    private function deleteBatch(array $batch, IndexStore $store, $bar): array
    {
        FreshUsages::refresh($store, array_map(fn ($asset) => $asset->id(), $batch));

        $unused = Unused::make($store);
        $until = microtime(true) + Defaults::$deleteSeconds;
        $results = [];

        foreach ($batch as $asset) {
            $results[] = $this->deleteAsset($asset, $unused);
            $bar->advance();

            if (microtime(true) >= $until) {
                break;
            }
        }

        return $results;
    }

    /** @return string|null why it is still there, or null when it is gone */
    private function deleteAsset($asset, Unused $unused): ?string
    {
        // A merge of duplicates can have deleted it since the list was made.
        if (! $asset->disk()->exists($asset->path())) {
            return __('asset-usage::messages.errors.asset_missing', [], 'en');
        }

        if ($blocker = $unused->blocker($asset, 'en')) {
            return $blocker;
        }

        try {
            return (new Trash)->delete($asset, Source::CLI) ? null : __('asset-usage::messages.errors.delete_cancelled', [], 'en');
        } catch (TrashFailed $e) {
            return $e->translated('en');
        }
    }

    /**
     * @param  string[]  $patterns
     */
    private function matchesAny(string $path, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (fnmatch($pattern, $path) || fnmatch($pattern, basename($path))) {
                return true;
            }
        }

        return false;
    }
}
