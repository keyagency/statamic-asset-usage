<?php

namespace KeyAgency\AssetUsage\Usage;

/**
 * Reads all content again to see whether something refers to a handful of
 * assets, whatever the index says. The index only hears about changes Statamic
 * fires an event for, so a deploy, a git pull or an import can leave it calling
 * an asset unused that isn't. That is fine for a list, not for a deletion.
 */
final class FreshUsages
{
    /**
     * @param  string[]  $assetIds
     * @return UsageIndex with every item that refers to one of the assets
     */
    public static function of(array $assetIds): UsageIndex
    {
        $index = new UsageIndex;

        IndexChanges::apply($index, self::changes($assetIds));

        return $index;
    }

    /**
     * Adds what the index is missing about these assets to it.
     *
     * @param  string[]  $assetIds
     * @return UsageIndex the same as of(), without what only the index says
     */
    public static function refresh(IndexStore $store, array $assetIds): UsageIndex
    {
        $index = new UsageIndex;

        if ($changes = self::changes($assetIds)) {
            $store->change($changes);
            IndexChanges::apply($index, $changes);
        }

        return $index;
    }

    /** @return array<int, array> */
    private static function changes(array $assetIds): array
    {
        if ($assetIds === []) {
            return [];
        }

        $wanted = array_flip($assetIds);
        $containers = Containers::make();
        $extractor = new ReferenceExtractor($containers);
        $changes = [];

        foreach ((new Items($containers))->all() as $item) {
            $found = $item->references($extractor);

            if (array_intersect_key($found, $wanted)) {
                $changes[] = IndexChanges::put($item, $found);
            }
        }

        return $changes;
    }
}
