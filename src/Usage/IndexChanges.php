<?php

namespace KeyAgency\AssetUsage\Usage;

/**
 * Changes to the index as plain data, so the ones made while it is being
 * rebuilt can be stored and applied to the new index once that is done. A
 * rebuild reads each item once, so without this a save after that moment would
 * be lost.
 */
final class IndexChanges
{
    /** @param  array<string, string[]>  $found  asset id => dotted field paths */
    public static function put(Item $item, array $found): array
    {
        return [
            'do' => 'put',
            'key' => $item->itemKey(),
            'item' => ['type' => $item->type, 'key' => $item->key, 'site' => $item->site, 'title' => $item->title, 'editUrl' => $item->editUrl, 'group' => $item->group],
            'found' => $found,
        ];
    }

    public static function forget(string $itemKey): array
    {
        return ['do' => 'forget', 'key' => $itemKey];
    }

    public static function forgetPrefix(string $prefix): array
    {
        return ['do' => 'forget_prefix', 'prefix' => $prefix];
    }

    public static function forgetAsset(string $assetId): array
    {
        return ['do' => 'forget_asset', 'asset' => $assetId];
    }

    /** @param  array<int, array>  $changes */
    public static function apply(UsageIndex $index, array $changes): void
    {
        foreach ($changes as $change) {
            match ($change['do']) {
                'put' => $index->put(new Item(...$change['item'], data: []), $change['found']),
                'forget' => $index->forget($change['key']),
                'forget_prefix' => $index->forgetPrefix($change['prefix']),
                'forget_asset' => $index->forgetAsset($change['asset']),
            };
        }
    }

    /**
     * An item's last change is the only one that counts, so a page saved over
     * and over during a rebuild doesn't pile up.
     *
     * @param  array<int, array>  $stored
     * @param  array<int, array>  $changes
     * @return array<int, array>
     */
    public static function merge(array $stored, array $changes): array
    {
        $keys = array_flip(array_filter(array_column($changes, 'key')));

        $kept = array_filter($stored, fn (array $change) => ! isset($change['key'], $keys[$change['key']]));

        return [...array_values($kept), ...$changes];
    }
}
