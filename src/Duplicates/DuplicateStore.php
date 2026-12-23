<?php

namespace KeyAgency\AssetUsage\Duplicates;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * The hash of every file that was read to look for duplicates, with the file
 * version it belongs to, so a file is read once and not on every visit. Next
 * to the usage index in storage, for the same reasons.
 */
class DuplicateStore
{
    public function path(): string
    {
        return storage_path('statamic/asset-usage/duplicates.json');
    }

    /** @return array<string, array{version: string, hash: ?string}> by asset id; a file that couldn't be read has no hash */
    public function records(): array
    {
        if (! File::exists($this->path())) {
            return [];
        }

        $records = json_decode((string) File::get($this->path()), true);

        return is_array($records) ? $records : [];
    }

    /** @param  callable(array): array  $change  gets the records as they are and returns them as they should be */
    public function change(callable $change): void
    {
        Cache::lock('asset-usage-duplicates', 30)->block(15, function () use ($change) {
            File::ensureDirectoryExists(dirname($this->path()));

            $temp = $this->path().'.'.bin2hex(random_bytes(4));

            File::put($temp, json_encode($change($this->records()), JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
            File::move($temp, $this->path());
        });
    }
}
