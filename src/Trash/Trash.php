<?php

namespace KeyAgency\AssetUsage\Trash;

use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use KeyAgency\AssetUsage\Compression\Analyzer;
use KeyAgency\AssetUsage\Compression\Backups;
use KeyAgency\AssetUsage\Log\Source;
use KeyAgency\AssetUsage\Support\AssetCopy;
use KeyAgency\AssetUsage\Support\FileLock;
use KeyAgency\AssetUsage\Support\FilesBusy;
use KeyAgency\AssetUsage\Support\Settings;
use KeyAgency\AssetUsage\Usage\Containers;
use RuntimeException;
use Statamic\Contracts\Assets\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Support\Str;
use Throwable;

/**
 * Files deleted through this addon, kept in storage so they can be put back:
 * one directory per deletion, with the file and a meta.json. The log entry of
 * the deletion holds the id. Deletions made elsewhere, such as in the asset
 * browser, don't pass through here.
 */
class Trash
{
    /** The deletion going on, for the log to refer to. */
    private static ?string $current = null;

    public static function current(): ?string
    {
        return self::$current;
    }

    public function directory(): string
    {
        return storage_path('statamic/asset-usage/trash');
    }

    /**
     * Deletes an asset, keeping its file first unless the trash is off.
     *
     * @param  string  $source  where it is deleted, see Source
     * @return bool false when a listener cancelled the deletion
     *
     * @throws TrashFailed when the file couldn't be kept, in which case it is still there
     */
    public function delete(Asset $asset, string $source): bool
    {
        $path = $asset->path();
        $disk = $asset->disk();
        $id = Settings::trashDays() === 0 ? null : $this->keep($asset);

        self::$current = $id;

        try {
            return Source::during($source, fn () => $asset->delete()) !== false;
        } finally {
            self::$current = null;

            if ($id && $disk->exists($path)) {
                $this->discard($id);
            }
        }
    }

    /**
     * Puts the file back where it was, with its alt text, focal point and
     * other data. References that were removed since don't come back.
     *
     * @throws TrashFailed
     */
    public function restore(string $id): Asset
    {
        try {
            return FileLock::during(fn () => $this->restoreNow($id));
        } catch (FilesBusy $e) {
            throw new TrashFailed('busy', $e);
        }
    }

    private function restoreNow(string $id): Asset
    {
        if (! ($meta = $this->meta($id)) || ! File::exists($this->file($id))) {
            throw new TrashFailed('trash_missing');
        }

        $container = AssetContainer::findByHandle($meta['container']);

        if (! $container || ! Containers::isEnabled($meta['container'])) {
            throw new TrashFailed('trash_container_missing');
        }

        if ($container->disk()->exists($meta['path'])) {
            throw new TrashFailed('trash_path_taken');
        }

        try {
            $asset = $this->putBack($id, $meta, $container);
        } catch (Throwable $e) {
            report($e);

            // Nothing was there before, so what is there now is what this left behind.
            $container->disk()->delete($meta['path']);

            throw new TrashFailed('trash_restore_failed', $e);
        }

        if ($meta['compressed'] ?? false) {
            (new Backups)->markCompressed($asset, Analyzer::version($asset));
        }

        $this->discard($id);

        return $asset;
    }

    public function has(?string $id): bool
    {
        return $id !== null && $this->meta($id) !== null;
    }

    /** Null when files are kept forever. */
    public function expiresAt(string $id): ?Carbon
    {
        $days = Settings::trashDays();
        $deletedAt = $this->meta($id)['deleted_at'] ?? null;

        return $days === null || ! $deletedAt ? null : Carbon::parse($deletedAt)->addDays($days);
    }

    /**
     * Deletes what has been in the trash longer than `trash_days`, or
     * everything. A directory without a readable meta.json can't be restored
     * and goes after a day; before that it can be a deletion still going on.
     *
     * @return int the number of files deleted
     */
    public function prune(bool $everything = false): int
    {
        if (! File::isDirectory($this->directory())) {
            return 0;
        }

        $pruned = 0;

        foreach (File::directories($this->directory()) as $directory) {
            $id = basename($directory);
            $known = $this->has($id);

            $expired = $known
                ? $everything || $this->expiresAt($id)?->isPast()
                : File::lastModified($directory) < now()->subDay()->getTimestamp();

            if ($expired) {
                File::deleteDirectory($directory);
                $pruned++;
            }
        }

        return $pruned;
    }

    /** @return array{files: int, bytes: int} */
    public function totals(): array
    {
        $files = File::isDirectory($this->directory())
            ? array_filter(File::allFiles($this->directory()), fn ($file) => $file->getFilename() === 'file')
            : [];

        return ['files' => count($files), 'bytes' => array_sum(array_map(fn ($file) => $file->getSize(), $files))];
    }

    private function keep(Asset $asset): string
    {
        $id = (string) Str::uuid();

        try {
            AssetCopy::to($asset, $this->file($id));

            File::put($this->path($id).'/meta.json', json_encode([
                'container' => $asset->container()->handle(),
                'path' => $asset->path(),
                'data' => $asset->data()->all(),
                // So a compressed image isn't offered again once it is put back.
                'compressed' => (new Backups)->producedCurrentFile($asset, Analyzer::version($asset)),
                'deleted_at' => now()->toIso8601String(),
            ], JSON_THROW_ON_ERROR));
        } catch (Throwable $e) {
            report($e);
            $this->discard($id);

            throw new TrashFailed('trash_failed', $e);
        }

        return $id;
    }

    private function putBack(string $id, array $meta, $container): Asset
    {
        $stream = fopen($this->file($id), 'rb');

        try {
            $container->disk()->filesystem()->writeStream($meta['path'], $stream);
        } finally {
            is_resource($stream) && fclose($stream);
        }

        if ((int) $container->disk()->size($meta['path']) !== File::size($this->file($id))) {
            throw new RuntimeException("{$meta['path']} could not be written completely.");
        }

        $asset = $container->makeAsset($meta['path'])->data($meta['data'])->syncOriginal();

        if ($asset->save() === false) {
            throw new RuntimeException("Saving {$meta['path']} was cancelled.");
        }

        return $asset;
    }

    private function discard(string $id): void
    {
        File::deleteDirectory($this->path($id));
    }

    private function meta(string $id): ?array
    {
        if (! Str::isUuid($id) || ! File::exists($path = $this->path($id).'/meta.json')) {
            return null;
        }

        $meta = json_decode((string) File::get($path), true);

        return is_array($meta) && isset($meta['container'], $meta['path']) ? $meta + ['data' => []] : null;
    }

    private function file(string $id): string
    {
        return $this->path($id).'/file';
    }

    private function path(string $id): string
    {
        return $this->directory().'/'.$id;
    }
}
