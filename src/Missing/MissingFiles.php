<?php

namespace KeyAgency\AssetUsage\Missing;

use KeyAgency\AssetUsage\Support\Settings;
use KeyAgency\AssetUsage\Usage\Containers;
use KeyAgency\AssetUsage\Usage\Item;
use KeyAgency\AssetUsage\Usage\Items;
use KeyAgency\AssetUsage\Usage\Reference;
use KeyAgency\AssetUsage\Usage\ReferenceExtractor;
use KeyAgency\AssetUsage\Usage\Usage;
use Statamic\Facades\AssetContainer;
use Throwable;

/**
 * References to files that don't exist. The usage index can't tell: it only
 * knows references to files that do.
 *
 * It reports what is certain and stays silent about the rest: plain text that
 * could be a path, a URL on another domain, a path a template puts together.
 * That is the opposite of the usage scan, which rather counts too much.
 */
final class MissingFiles
{
    /** Where the path in a URL ends. A space or bracket in a file name is encoded there. */
    private const URL_PATH = '/\G[^\s"\'`()<>\[\]{}$*?#|\\\\,;]+/';

    /** @var array<string, bool> */
    private array $missing = [];

    /** @var array<string, string[]>|null */
    private ?array $byName = null;

    private readonly Containers $containers;

    private readonly AssetsFields $assetsFields;

    public function __construct()
    {
        $this->containers = Containers::make();
        $this->assetsFields = new AssetsFields;
    }

    /**
     * Reads items for about this many seconds, and always at least one. The
     * time starts at the first item, so getting there can't use it up.
     *
     * @param  array{part?: int, record?: int, done?: int}  $from  the `next` of the scan before
     * @return array{found: array<int, array{id: string, usage: Usage}>, done: int, next: ?array{part: int, record: int, done: int}}
     */
    public function scan(array $from, float $seconds): array
    {
        $done = $from['done'] ?? 0;
        $record = $from['record'] ?? 0;
        $until = null;
        $found = [];

        foreach (array_slice((new Items($this->containers))->parts(), $from['part'] ?? 0, preserve_keys: true) as $part => $items) {
            $last = null;

            foreach ($items($record) as $position => $item) {
                // An entry and its draft share a position, so they are read in the same request.
                if ($until !== null && $position !== $last && microtime(true) >= $until) {
                    return ['found' => $found, 'done' => $done, 'next' => ['part' => $part, 'record' => $position, 'done' => $done]];
                }

                $until ??= microtime(true) + $seconds;
                $last = $position;
                $done++;

                foreach ($this->in($item) as $id => $fields) {
                    foreach (array_keys($fields) as $field) {
                        $found[] = ['id' => $id, 'usage' => $item->usage((string) $field)];
                    }
                }
            }

            $record = 0;
        }

        return ['found' => $found, 'done' => $done, 'next' => null];
    }

    /**
     * Files elsewhere with the same name, which is what is left when a file was
     * moved outside Statamic.
     *
     * @return string[] asset ids
     */
    public function sameName(Reference $reference): array
    {
        if ($this->byName === null) {
            $this->byName = [];

            foreach ($this->containers->assetIds() as $id) {
                $this->byName[strtolower(Reference::parse($id)->basename())][] = $id;
            }
        }

        return $this->byName[strtolower($reference->basename())] ?? [];
    }

    /** @return array<string, array<string, true>> asset id => field paths */
    private function in(Item $item): array
    {
        $found = [];

        foreach ($this->references($item) as [$reference, $field]) {
            if ($this->isMissing($reference)) {
                $found[$reference->id()][$field] = true;
            }
        }

        return $found;
    }

    private function references(Item $item): iterable
    {
        yield from $this->assetsFields->in($item);

        $isTemplate = $item->type === 'template';

        foreach ($this->strings($item->data) as $field => $value) {
            $value = ReferenceExtractor::decoded($value);

            yield from $this->explicit($value, (string) $field, $isTemplate);

            if ($isTemplate || Settings::scansUrls()) {
                yield from $this->urls($value, (string) $field);
            }
        }
    }

    /** `asset::container::path`, and in a template `container::path` as well. */
    private function explicit(string $value, string $field, bool $isTemplate): iterable
    {
        if (! str_contains($value, '::')) {
            return;
        }

        // A link field or an image in Bard is the reference and nothing else, so its path can hold anything.
        if (! $isTemplate && preg_match('/^(?:statamic:\/\/)?asset::([^:\s]+)::([^\r\n"<>]+)$/', $value, $match)) {
            if ($reference = $this->linked($match[1], $match[2])) {
                yield [$reference, $field];
            }

            return;
        }

        $containers = $isTemplate ? implode('|', array_map(preg_quote(...), $this->containers->handles())) : '[^:\s"\'()<>]+';
        $before = $isTemplate ? '(?<![\w.\-\/:])(?:asset::)?' : 'asset::';

        if ($containers === '') {
            return;
        }

        preg_match_all("~{$before}({$containers})::~", $value, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($matches as [[$prefix, $offset], [$container]]) {
            if ($path = $this->pathAt($container, $value, $offset + strlen($prefix))) {
                yield [new Reference($container, $path), $field];
            }
        }
    }

    /** Statamic reads a link up to a `?` or `#` (`report.pdf#page=2`), but a file name can hold those as well. */
    private function linked(string $container, string $path): ?Reference
    {
        if (! $this->isMissing($whole = Reference::make($container, $path))) {
            return null;
        }

        $file = preg_split('/[?#]/', $path, 2)[0];

        return $file === $path ? $whole : ($file === '' ? null : Reference::make($container, $file));
    }

    private function urls(string $value, string $field): iterable
    {
        $seen = [];

        foreach ($this->containers->urlPrefixes() as ['prefix' => $prefix, 'container' => $container]) {
            $offset = 0;

            while (($position = strpos($value, $prefix, $offset)) !== false) {
                $offset = $position + strlen($prefix);

                // `https://example.org/assets/a.jpg` and `/old/assets/a.jpg` are somewhere else.
                if ($position > 0 && preg_match('/[\w.\-\/:%}]/', $value[$position - 1]) === 1) {
                    continue;
                }

                // Two containers can share the start of their URL; the file may be in either.
                $seen[$position][] = [$container, $offset];
            }
        }

        foreach ($seen as $candidates) {
            $paths = array_map(fn (array $candidate) => $this->pathAt($candidate[0], $value, $candidate[1]), $candidates);

            if (! in_array(null, $paths, true)) {
                yield [new Reference($candidates[0][0], $paths[0]), $field];
            }
        }
    }

    /** The path that starts here, or null when the file exists or this isn't certain to be one. */
    private function pathAt(string $container, string $value, int $offset): ?string
    {
        if ($this->containers->startingWith($container, $value, $offset) || ! preg_match(self::URL_PATH, $value, $match, 0, $offset)) {
            return null;
        }

        // What follows is filled in later: `/assets/photo-{{ slug }}.jpg`.
        if (in_array($value[$offset + strlen($match[0])] ?? '', ['{', '$', '*', '[', '\\'], true)) {
            return null;
        }

        $path = ltrim(rawurldecode(rtrim($match[0], '.:!')), '/');

        return preg_match('/\.[a-z0-9]{2,5}$/i', $path) === 1 ? $path : null;
    }

    private function isMissing(Reference $reference): bool
    {
        return $this->missing[$reference->id()] ??= $this->checkMissing($reference);
    }

    private function checkMissing(Reference $reference): bool
    {
        if ($this->containers->resolveExplicit($reference->container, $reference->path)) {
            return false;
        }

        if (! $container = AssetContainer::findByHandle($reference->container)) {
            return true;
        }

        if (! Containers::isEnabled($reference->container)) {
            return false;
        }

        // The list of files leaves out hidden ones, and can be behind when a file was put on the disk directly.
        try {
            return ! $container->disk()->exists($reference->path);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** @return iterable<string, string> dotted path => text */
    private function strings(array $data, string $prefix = ''): iterable
    {
        foreach ($data as $key => $value) {
            if (is_string($value) && $value !== '') {
                yield $prefix.$key => $value;
            } elseif (is_array($value)) {
                yield from $this->strings($value, "{$prefix}{$key}.");
            }
        }
    }
}
