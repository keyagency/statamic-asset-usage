<?php

namespace KeyAgency\AssetUsage\Support;

use RuntimeException;
use Throwable;

/** Another merge, deletion or restore is going on. Nothing was changed. */
final class FilesBusy extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct($this->translated('en'), 0, $previous);
    }

    public function translated(?string $locale = null): string
    {
        return __('asset-usage::messages.errors.busy', [], $locale);
    }
}
