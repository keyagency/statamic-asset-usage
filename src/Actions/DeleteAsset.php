<?php

namespace KeyAgency\AssetUsage\Actions;

use Exception;
use KeyAgency\AssetUsage\Support\Runs;
use KeyAgency\AssetUsage\Support\Settings;
use KeyAgency\AssetUsage\Usage\FreshUsages;
use KeyAgency\AssetUsage\Usage\IndexStore;
use KeyAgency\AssetUsage\Usage\Reference;
use KeyAgency\AssetUsage\Usage\Usage;
use KeyAgency\AssetUsage\Usage\UsageIndex;
use Statamic\Actions\Delete;
use Statamic\Contracts\Assets\Asset;
use Statamic\Contracts\Assets\AssetFolder;
use Statamic\Facades\Site;

/**
 * Statamic's own Delete action, which it replaces by having the same handle,
 * with a warning when an asset is still used. For anything but assets and
 * asset folders it is the original.
 */
class DeleteAsset extends Delete
{
    protected static $handle = 'delete';

    private const LISTED = 5;

    /**
     * The warning is a component of its own, because Statamic shows its
     * `warningText` as a single line. Read from the index, because Statamic
     * asks for this once per row in the asset browser.
     */
    public function toArray()
    {
        $usage = $this->indexedUsage();

        return [
            ...parent::toArray(),
            'usage' => $usage,
            ...($usage ? ['component' => 'asset-usage-delete-warning', 'selected' => $this->items->count()] : []),
        ];
    }

    private function indexedUsage(): ?array
    {
        $store = new IndexStore;

        if (Settings::assetsInUse() === 'allow' || ! $this->isAboutAssets() || $store->isStale()) {
            return null;
        }

        $index = $store->indexOrEmpty();

        return $this->describe($this->usedIds($index), $index);
    }

    /** Content is read again before anything is refused or let through. */
    public function run($items, $values)
    {
        if (Settings::assetsInUse() === 'block' && $this->isAboutAssets()) {
            Runs::raiseTimeLimit();

            $ids = $items->flatMap(fn ($item) => $item instanceof AssetFolder ? $item->assets(true)->map->id() : [$item->id()])->all();
            $index = FreshUsages::of($ids);

            if ($usage = $this->describe(array_values(array_filter($ids, $index->isUsed(...))), $index)) {
                throw new Exception($this->message($usage));
            }
        }

        return parent::run($items, $values);
    }

    private function isAboutAssets(): bool
    {
        return $this->items->first() instanceof Asset || $this->items->first() instanceof AssetFolder;
    }

    /** @return string[] */
    private function usedIds(UsageIndex $index): array
    {
        return $this->items->flatMap(function ($item) use ($index) {
            if ($item instanceof Asset) {
                return $index->isUsed($item->id()) ? [$item->id()] : [];
            }

            $prefix = $item->container()->handle().'::'.trim($item->path(), '/').'/';

            return array_filter($index->usedAssetIds(), fn (string $id) => str_starts_with($id, $prefix));
        })->values()->all();
    }

    /**
     * @param  string[]  $used
     * @return array{text: string, items: array<int, array{title: string, type: ?string}>, more: ?string, blocked: ?string}|null
     */
    private function describe(array $used, UsageIndex $index): ?array
    {
        if ($used === []) {
            return null;
        }

        if ($this->items->count() === 1 && $this->items->first() instanceof Asset) {
            $key = 'single';
            $count = $index->countFor($used[0]);
            // Every field counts as a place, so an item with several gets one line that says how many.
            $groups = collect($index->for($used[0]))
                ->groupBy(fn (Usage $usage) => $usage->itemKey())
                ->take(self::LISTED);
            $listed = $groups->flatten(1)->count();
            $items = $groups->map(fn ($usages) => [
                'title' => $usages[0]->title,
                'type' => $this->typeOf($usages[0]).($usages->count() > 1 ? ", {$usages->count()}×" : ''),
            ]);
        } else {
            $key = 'several';
            $count = count($used);
            $items = collect($used)
                ->take(self::LISTED)
                ->map(fn (string $id) => ['title' => Reference::parse($id)->path, 'type' => null]);
            $listed = $items->count();
        }

        $more = $count - $listed;

        return [
            'text' => trans_choice("asset-usage::messages.in_use.{$key}", $count, ['count' => $count]),
            'items' => $items->values()->all(),
            'more' => $more > 0 ? __('asset-usage::messages.in_use.more', ['count' => $more]) : null,
            'blocked' => Settings::assetsInUse() === 'block' ? __('asset-usage::messages.in_use.blocked') : null,
        ];
    }

    private function typeOf(Usage $usage): string
    {
        $site = $usage->site && Site::hasMultiple() ? Site::get($usage->site)?->name() : null;

        return $usage->typeLabel().($site ? ", {$site}" : '');
    }

    /** One line for the notification, without tags because Statamic shows it as HTML before 6.44.3. */
    private function message(array $usage): string
    {
        $items = array_map(fn (array $item) => $item['title'].($item['type'] ? " ({$item['type']})" : ''), $usage['items']);
        $list = implode(', ', array_filter([...$items, $usage['more']]));

        return str_replace(['<', '>'], '', "{$usage['text']} {$list}. {$usage['blocked']}");
    }
}
