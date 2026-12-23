<?php

namespace KeyAgency\AssetUsage\Usage;

use Statamic\Facades\Collection;
use Statamic\Facades\Taxonomy;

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
        /** The handle of the collection or taxonomy an entry or a term belongs to. */
        public readonly ?string $group = null,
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

    /** The collection or taxonomy where there is one, because that says more than "Entry". */
    public function typeLabel(): string
    {
        $type = __('asset-usage::messages.item_type.'.$this->type);

        $group = match (true) {
            $this->group === null => null,
            $this->type === 'term' => Taxonomy::findByHandle($this->group)?->title(),
            default => Collection::findByHandle($this->group)?->title(),
        };

        if (! $group) {
            return $type;
        }

        return __($group).($this->type === 'entry_draft' ? ", {$type}" : '');
    }

    /** What the lists in the CP show. The label isn't stored, so it follows the language and a renamed collection. */
    public function toDisplayArray(): array
    {
        return [...$this->toArray(), 'type_label' => $this->typeLabel()];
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
            'group' => $this->group,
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
            group: $usage['group'] ?? null,
        );
    }
}
