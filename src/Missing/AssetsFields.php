<?php

namespace KeyAgency\AssetUsage\Missing;

use KeyAgency\AssetUsage\Usage\Item;
use KeyAgency\AssetUsage\Usage\Reference;
use Statamic\Facades\AssetContainer;
use Statamic\Fields\Fields;

/**
 * What the assets fields of an item hold. The value is a bare path, which only
 * the blueprint can tell from any other text once the file is gone. A fieldtype
 * of an addon that has fields inside it isn't looked into.
 */
final class AssetsFields
{
    /** @var array<string, Fields> */
    private array $fields = [];

    private ?string $onlyContainer = null;

    /** @return array<int, array{0: Reference, 1: string}> each reference with its dotted field path */
    public function in(Item $item): array
    {
        if (! $blueprint = $item->blueprint ? ($item->blueprint)() : null) {
            return [];
        }

        $key = $blueprint->namespace().'.'.$blueprint->handle();

        return iterator_to_array($this->walk($this->fields[$key] ??= $blueprint->fields(), $item->data, ''), false);
    }

    private function walk(Fields $fields, array $data, string $prefix): iterable
    {
        foreach ($fields->all() as $handle => $field) {
            if (! $value = $data[$handle] ?? null) {
                continue;
            }

            $path = $prefix.$handle;

            if ($field->type() === 'assets') {
                yield from $this->references($field->get('container') ?? $this->onlyContainer(), $value, $path);
            } elseif (is_array($value)) {
                yield from match ($field->type()) {
                    'group' => $this->walk($this->nested($field->get('fields')), $value, "{$path}."),
                    'grid' => $this->rows($field, $value, $path),
                    'replicator' => $this->sets($field, $value, $path, ''),
                    'bard' => $this->sets($field, $value, $path, 'attrs.values'),
                    default => [],
                };
            }
        }
    }

    private function references(?string $container, mixed $value, string $path): iterable
    {
        foreach ((array) $value as $key => $file) {
            if (! is_string($file) || trim($file, '/') === '') {
                continue;
            }

            // Some save the id of the asset instead of its path.
            $reference = str_contains($file, '::') ? Reference::parse($file) : ($container ? Reference::make($container, $file) : null);

            if ($reference) {
                yield [$reference, is_array($value) ? "{$path}.{$key}" : $path];
            }
        }
    }

    private function rows($field, array $rows, string $path): iterable
    {
        foreach ($rows as $key => $row) {
            if (is_array($row)) {
                yield from $this->walk($this->nested($field->get('fields')), $row, "{$path}.{$key}.");
            }
        }
    }

    /** @param  string  $inside  where a set keeps its values */
    private function sets($field, array $sets, string $path, string $inside): iterable
    {
        foreach ($sets as $key => $set) {
            $values = $inside === '' ? $set : data_get($set, $inside);
            $type = is_array($values) ? ($values['type'] ?? null) : null;

            if (is_string($type) && $config = $field->fieldtype()->flattenedSetsConfig()[$type]['fields'] ?? null) {
                yield from $this->walk($this->nested($config), $values, "{$path}.{$key}.".($inside === '' ? '' : "{$inside}."));
            }
        }
    }

    private function nested(?array $config): Fields
    {
        return $this->fields[md5(serialize($config))] ??= new Fields($config ?? []);
    }

    /** What Statamic assumes for a field that names no container. */
    private function onlyContainer(): ?string
    {
        if ($this->onlyContainer === null) {
            $containers = AssetContainer::all();
            $this->onlyContainer = $containers->count() === 1 ? $containers->first()->handle() : '';
        }

        return $this->onlyContainer ?: null;
    }
}
