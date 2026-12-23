<?php

namespace KeyAgency\AssetUsage\Support;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * One merge, deletion or restore at a time. Each checks first and changes
 * files after, so two at once can both pass a check that only holds for one:
 * two merges in opposite directions would delete both files.
 */
final class FileLock
{
    /** Everything that takes the lock ends well before this, so it only frees itself when PHP dies halfway. */
    private const SECONDS = 300;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     *
     * @throws FilesBusy before the callback has run
     */
    public static function during(Closure $callback): mixed
    {
        $lock = Cache::lock('asset-usage-files', self::SECONDS);

        try {
            $lock->block(Defaults::$fileLockWait);
        } catch (LockTimeoutException $e) {
            throw new FilesBusy($e);
        }

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }
}
