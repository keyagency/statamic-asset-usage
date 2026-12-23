<?php

namespace KeyAgency\AssetUsage\Trash;

use RuntimeException;
use Throwable;

final class TrashFailed extends RuntimeException
{
    /** @param  string  $reason  an `errors.*` lang key */
    public function __construct(public readonly string $reason, ?Throwable $previous = null)
    {
        parent::__construct(__("asset-usage::messages.errors.{$reason}", [], 'en'), 0, $previous);
    }

    public function translated(?string $locale = null): string
    {
        return __("asset-usage::messages.errors.{$this->reason}", [], $locale);
    }
}
