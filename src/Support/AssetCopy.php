<?php

namespace KeyAgency\AssetUsage\Support;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Statamic\Contracts\Assets\Asset;

/** Copies an asset's file into storage, before the file itself is replaced or deleted. */
final class AssetCopy
{
    /**
     * Copied to a temp file, checked against the size on the disk and only
     * then moved into place, so a copy that dies halfway (a full disk) never
     * passes for the file.
     *
     * @throws RuntimeException when the file couldn't be copied completely
     */
    public static function to(Asset $asset, string $path): void
    {
        $temp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';

        try {
            File::ensureDirectoryExists(dirname($path));

            $source = $asset->disk()->filesystem()->readStream($asset->path());
            $target = fopen($temp, 'wb');

            try {
                $copied = is_resource($source) && is_resource($target) ? stream_copy_to_stream($source, $target) : false;
            } finally {
                is_resource($source) && fclose($source);
                is_resource($target) && fclose($target);
            }

            if ($copied === false || $copied !== (int) $asset->disk()->size($asset->path())) {
                throw new RuntimeException("{$asset->id()} could not be copied completely.");
            }

            File::move($temp, $path);
        } finally {
            File::delete($temp);
        }
    }
}
