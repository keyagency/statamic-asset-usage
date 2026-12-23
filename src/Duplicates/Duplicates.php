<?php

namespace KeyAgency\AssetUsage\Duplicates;

use KeyAgency\AssetUsage\Compression\Analyzer;
use Statamic\Contracts\Assets\Asset;
use Statamic\Facades\AssetContainer;

/**
 * Files with the same contents within one container. Only within one, because
 * a field takes its assets from a single container, so a reference can't move
 * to a file in another.
 *
 * Only files of the same size are read: files that differ in size can't be
 * the same.
 */
final class Duplicates
{
    /** @var array<string, array<string, Asset>> */
    private array $candidates = [];

    public function __construct(private readonly DuplicateStore $store = new DuplicateStore) {}

    /**
     * Reads the files that weren't read before, for about this many seconds
     * and always at least one of them.
     *
     * @param  string[]  $containers
     * @param  bool  $retry  whether to read the files again that couldn't be read before
     * @return array{done: int, total: int, finished: bool}
     */
    public function scan(array $containers, float $seconds, bool $retry = false): array
    {
        $candidates = $this->candidates($containers);
        $records = $this->store->records();
        $pending = array_filter(
            $candidates,
            fn ($asset, $id) => ! ($record = $this->current($records, $id, $asset)) || ($retry && $record['hash'] === null),
            ARRAY_FILTER_USE_BOTH
        );

        $until = microtime(true) + $seconds;
        $found = [];

        foreach ($pending as $id => $asset) {
            $found[$id] = ['version' => Analyzer::version($asset), 'hash' => FileHash::of($asset)];

            if (microtime(true) >= $until) {
                break;
            }
        }

        $left = count($pending) - count($found);

        if ($found) {
            $this->store->change(fn (array $records) => $this->withoutGone(array_merge($records, $found), $candidates, $containers));
        }

        return ['done' => count($candidates) - $left, 'total' => count($candidates), 'finished' => $left === 0];
    }

    /**
     * @param  string[]  $containers
     * @return array<int, array<string, Asset>> assets by id
     */
    public function groups(array $containers): array
    {
        $records = $this->store->records();
        $groups = [];

        foreach ($this->candidates($containers) as $id => $asset) {
            if ($hash = $this->current($records, $id, $asset)['hash'] ?? null) {
                $groups[$asset->container()->handle().'/'.$hash][$id] = $asset;
            }
        }

        return array_values(array_filter($groups, fn (array $assets) => count($assets) > 1));
    }

    /** @param  string[]  $containers */
    public function unreadable(array $containers): int
    {
        $records = $this->store->records();

        return count(array_filter(
            $this->candidates($containers),
            fn ($asset, $id) => ($record = $this->current($records, $id, $asset)) && $record['hash'] === null,
            ARRAY_FILTER_USE_BOTH
        ));
    }

    private function current(array $records, string $id, $asset): ?array
    {
        $record = $records[$id] ?? null;

        return $record && $record['version'] === Analyzer::version($asset) ? $record : null;
    }

    /** Files that share their size with another one in their container. */
    private function candidates(array $containers): array
    {
        return array_merge([], ...array_map(fn (string $handle) => $this->candidates[$handle] ??= $this->sameSize($handle), $containers));
    }

    private function sameSize(string $handle): array
    {
        $sizes = [];

        foreach (AssetContainer::findByHandle($handle)?->queryAssets()->get() ?? [] as $asset) {
            if ($size = (int) $asset->size()) {
                $sizes[$size][$asset->id()] = $asset;
            }
        }

        return array_merge([], ...array_values(array_filter($sizes, fn (array $assets) => count($assets) > 1)));
    }

    /** Drops what these containers no longer hold; other containers keep their records. */
    private function withoutGone(array $records, array $candidates, array $containers): array
    {
        return array_filter(
            $records,
            fn (string $id) => isset($candidates[$id]) || ! in_array(explode('::', $id, 2)[0], $containers, true),
            ARRAY_FILTER_USE_KEY
        );
    }
}
