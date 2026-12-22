<?php

namespace KeyAgency\AssetUsage\Usage;

/**
 * One place where one asset is used: which item, in which site, and in which
 * field. Stored in the index and handed to the CP as-is.
 */
final class Usage
{
    public function __construct(
        public readonly string $type,
        public readonly string $key,
        public readonly ?string $site,
        public readonly string $title,
        public readonly ?string $editUrl,
        public readonly string $field,
    ) {}

    /**
     * Identifies the item this usage belongs to, so an incremental update can
     * drop everything a single item contributed. The site is part of it because
     * a term or a nav tree has one key per site.
     */
    public function itemKey(): string
    {
        return self::makeItemKey($this->type, $this->key, $this->site);
    }

    public static function makeItemKey(string $type, string $key, ?string $site): string
    {
        return $type.'::'.$key.'::'.($site ?? '-');
    }

    /** The site makeItemKey() put at the end, or null for an item without one. */
    public static function siteFromItemKey(string $itemKey): ?string
    {
        $site = substr($itemKey, strrpos($itemKey, '::') + 2);

        return $site === '-' ? null : $site;
    }

    /**
     * The start of every item key of one type whose key begins with
     * `$keyPrefix`, for forgetting a group of items at once.
     */
    public static function makeItemKeyPrefix(string $type, string $keyPrefix): string
    {
        return $type.'::'.$keyPrefix;
    }

    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'key' => $this->key,
            'site' => $this->site,
            'title' => $this->title,
            'url' => $this->editUrl,
            'field' => $this->field,
        ];
    }

    public static function fromArray(array $usage): self
    {
        return new self(
            type: $usage['type'],
            key: $usage['key'],
            site: $usage['site'] ?? null,
            title: $usage['title'] ?? '',
            editUrl: $usage['url'] ?? null,
            field: $usage['field'] ?? '',
        );
    }
}
