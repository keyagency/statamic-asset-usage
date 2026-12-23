<?php

namespace KeyAgency\AssetUsage\Usage;

use KeyAgency\AssetUsage\Support\Settings;

/**
 * Finds every asset reference in one item's data.
 *
 * The walk is deliberately generic rather than blueprint-driven: every format
 * Statamic uses is recognisable from the string itself (`asset::container::path`
 * for Link fields, Bard image nodes and Bard link marks, `statamic://asset::…`
 * inside Markdown and Bard HTML), and the one exception, the bare,
 * container-relative path an `assets` field stores, is resolved against the
 * list of paths that actually exist. That means nav trees and form submissions,
 * which have no useful blueprint, are covered by the same code, and so is any
 * addon fieldtype that stores one of the standard formats.
 */
final class ReferenceExtractor
{
    /**
     * Keys that hold ids, bookkeeping, set handles and Bard node names. A site
     * can name a field like this as well, so a value that could be a file name
     * is still scanned.
     */
    private const EXCLUDED_KEYS = [
        'id',
        'type',
        'blueprint',
        'created_by',
        'updated_by',
        'updated_at',
    ];

    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    private const DATE_PATTERN = '/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})?)?$/';

    /**
     * What comes before the path in `asset::{container}::{path}`, optionally
     * prefixed with `statamic://`. Where the path ends can't be read from the
     * string: a file name can hold spaces, brackets and quotes, the characters
     * these references also sit between. Containers::startingWith() knows.
     */
    private const EXPLICIT_PATTERN = '/asset::([^:\s"\'()<>]+)::/';

    /** @var array<string, string[]> assetId => dotted field paths, built per extract() */
    private array $found = [];

    public function __construct(private readonly Containers $containers) {}

    /**
     * @return array<string, string[]> asset id => the dotted field paths it appears in
     */
    public function extract(array $data): array
    {
        $this->found = [];

        $this->walk($data, '');

        return $this->found;
    }

    /**
     * References in a template, style or script. Besides the formats content
     * uses, these hold URLs without the first slash (`asset('assets/a.jpg')`),
     * ids (`Asset::find('assets::a.jpg')`) and paths between quotes. URLs count
     * whatever `scan_urls` says, which is about text fields.
     *
     * @param  array<int, string>  $lines  line number => line
     * @return array<string, string[]> asset id => the line numbers it appears on
     */
    public function extractFromCode(array $lines): array
    {
        $this->found = [];

        foreach ($lines as $number => $line) {
            foreach ($this->readings($line) as $reading) {
                $this->scanUrls($reading, (string) $number);
                $this->scanAfter($reading, $this->containers->codePrefixes(), (string) $number);
                $this->scanQuoted($reading, (string) $number);
            }
        }

        return $this->found;
    }

    /** @param  array<string, string>  $prefixes  what comes before a path => container handle */
    private function scanAfter(string $value, array $prefixes, string $path): void
    {
        foreach ($prefixes as $prefix => $container) {
            $offset = 0;

            while (($position = strpos($value, $prefix, $offset)) !== false) {
                $offset = $position + strlen($prefix);

                // `myassets/a.jpg` and `other.assets/a.jpg` are something else.
                if ($position === 0 || preg_match('/[\w.\-\/]/', $value[$position - 1]) !== 1) {
                    $this->recordAt($container, $value, $offset, $path);
                }
            }
        }
    }

    /** Every piece of text between two of the same quotes, so a quote inside another kind is read as well. */
    private function scanQuoted(string $value, string $path): void
    {
        foreach (['"', "'", '`'] as $quote) {
            foreach (array_slice(explode($quote, $value), 1, -1) as $text) {
                if (strlen($text) > 1024) {
                    continue;
                }

                foreach ($this->containers->resolveBarePath($text) as $reference) {
                    $this->record($reference, $path);
                }
            }
        }
    }

    private function walk(array $data, string $path): void
    {
        foreach ($data as $key => $value) {
            if ($this->isExcludedKey($key, $value)) {
                continue;
            }

            $childPath = $path === '' ? (string) $key : "{$path}.{$key}";

            if (is_string($value)) {
                $this->scan($value, $childPath);
            } elseif (is_array($value)) {
                $this->walk($value, $childPath);
            }
        }
    }

    private function scan(string $value, string $path): void
    {
        if ($value === '' || $this->isStructuralValue($value)) {
            return;
        }

        $this->scanBarePath($value, $path);

        foreach ($this->readings($value) as $reading) {
            $this->scanExplicit($reading, $path);

            if (Settings::scansUrls()) {
                $this->scanUrls($reading, $path);
            }
        }
    }

    /**
     * The value as it is and, when that differs, as it reads without HTML
     * entities (`a&amp;b.jpg`) and without the escaped slashes of JSON.
     *
     * @return string[]
     */
    private function readings(string $value): array
    {
        $decoded = self::decoded($value);

        return $decoded === $value ? [$value] : [$value, $decoded];
    }

    public static function decoded(string $value): string
    {
        return html_entity_decode(str_replace('\/', '/', $value), ENT_QUOTES | ENT_HTML5);
    }

    private function scanExplicit(string $value, string $path): void
    {
        if (! str_contains($value, 'asset::')) {
            return;
        }

        preg_match_all(self::EXPLICIT_PATTERN, $value, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($matches as [[$prefix, $offset], [$container]]) {
            $this->recordAt($container, $value, $offset + strlen($prefix), $path);
        }
    }

    /**
     * An `assets` field stores a plain container-relative path, and some fields
     * an asset id (`container::path`), so the whole value is the reference;
     * anything else in the string means it isn't one.
     */
    private function scanBarePath(string $value, string $path): void
    {
        if (strlen($value) > 1024) {
            return;
        }

        foreach ($this->containers->resolveBarePath($value) as $reference) {
            $this->record($reference, $path);
        }

        if (($id = Reference::parse($value)) && $reference = $this->containers->resolveExplicit($id->container, $id->path)) {
            $this->record($reference, $path);
        }
    }

    private function scanUrls(string $value, string $path): void
    {
        foreach ($this->containers->urlPrefixes() as ['prefix' => $prefix, 'container' => $container]) {
            $offset = 0;

            while (($position = strpos($value, $prefix, $offset)) !== false) {
                $offset = $position + strlen($prefix);

                $this->recordAt($container, $value, $offset, $path);
            }
        }
    }

    private function recordAt(string $container, string $value, int $offset, string $path): void
    {
        if ($reference = $this->containers->startingWith($container, $value, $offset)) {
            $this->record($reference, $path);
        }
    }

    private function record(Reference $reference, string $path): void
    {
        $id = $reference->id();

        if (! in_array($path, $this->found[$id] ?? [], true)) {
            $this->found[$id][] = $path;
        }
    }

    private function isExcludedKey(int|string $key, mixed $value): bool
    {
        return is_string($value)
            && in_array($key, self::EXCLUDED_KEYS, true)
            && ! str_contains($value, '.');
    }

    private function isStructuralValue(string $value): bool
    {
        /*
         * Both patterns start on a hexadecimal digit, so anything else is
         * content. Worth the check: this runs on every string value scanned.
         */
        if (! ctype_xdigit($value[0])) {
            return false;
        }

        return preg_match(self::UUID_PATTERN, $value) === 1
            || preg_match(self::DATE_PATTERN, $value) === 1;
    }
}
