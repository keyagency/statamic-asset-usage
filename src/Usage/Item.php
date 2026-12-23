<?php

namespace KeyAgency\AssetUsage\Usage;

use Closure;

/**
 * A scannable piece of content, flattened to the handful of things the index
 * needs: how to identify it, how to link to it, and its data.
 */
final class Item
{
    public function __construct(
        public readonly string $type,
        public readonly string $key,
        public readonly ?string $site,
        public readonly string $title,
        public readonly ?string $editUrl,
        public readonly array $data,
        /** The handle of the collection or taxonomy an entry or a term belongs to. */
        public readonly ?string $group = null,
        /** Gives the blueprint of the data, for what can only be told from the kind of field. */
        public readonly ?Closure $blueprint = null,
    ) {}

    public function itemKey(): string
    {
        return Usage::makeItemKey($this->type, $this->key, $this->site);
    }

    /** Asset references of this item, which in a template take other forms than in content. */
    public function references(ReferenceExtractor $extractor): array
    {
        return $this->type === 'template' ? $extractor->extractFromCode($this->data) : $extractor->extract($this->data);
    }

    public function usage(string $field): Usage
    {
        return new Usage(
            type: $this->type,
            key: $this->key,
            site: $this->site,
            title: $this->title,
            editUrl: $this->editUrl,
            field: $field,
            group: $this->group,
        );
    }
}
