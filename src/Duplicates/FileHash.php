<?php

namespace KeyAgency\AssetUsage\Duplicates;

use Statamic\Contracts\Assets\Asset;
use Throwable;

final class FileHash
{
    /** Read as a stream, so a video doesn't have to fit in memory. Null when the file can't be read completely. */
    public static function of(Asset $asset): ?string
    {
        $stream = null;

        try {
            $stream = $asset->disk()->filesystem()->readStream($asset->path());

            if (! is_resource($stream)) {
                return null;
            }

            $context = hash_init('sha256');
            $read = hash_update_stream($context, $stream);

            return $read === (int) $asset->disk()->size($asset->path()) ? hash_final($context) : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        } finally {
            is_resource($stream) && fclose($stream);
        }
    }
}
