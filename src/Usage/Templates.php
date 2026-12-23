<?php

namespace KeyAgency\AssetUsage\Usage;

use Generator;
use Illuminate\Support\Facades\File;
use KeyAgency\AssetUsage\Support\Settings;
use Symfony\Component\Finder\Finder;

/**
 * The site's own templates, styles and scripts. These only exist as files,
 * whatever driver the content uses, so this is the one source that is read
 * from the disk.
 */
final class Templates
{
    private const EXTENSIONS = ['html', 'php', 'twig', 'css', 'scss', 'sass', 'less', 'js', 'mjs', 'cjs', 'ts', 'jsx', 'tsx', 'vue', 'svelte', 'json', 'md', 'xml'];

    /** @return Generator<string, string> path relative to the project => full path */
    public static function files(): Generator
    {
        $seen = [];

        foreach (Settings::templatePaths() as $path) {
            $path = self::isAbsolute($path) ? $path : base_path($path);

            foreach (self::in($path) as $file) {
                $relative = self::relative($file);

                if (! isset($seen[$relative])) {
                    $seen[$relative] = true;

                    yield $relative => $file;
                }
            }
        }
    }

    /**
     * The lines that hold something, keyed by line number, which is what a
     * usage shows as its place in the file.
     *
     * @return array<int, string>
     */
    public static function lines(string $file): array
    {
        $lines = [];

        foreach (preg_split('/\r\n|\r|\n/', (string) @file_get_contents($file)) as $index => $line) {
            if (trim($line) !== '') {
                $lines[$index + 1] = $line;
            }
        }

        return $lines;
    }

    /** @return iterable<string> */
    private static function in(string $path): iterable
    {
        if (File::isFile($path)) {
            return [$path];
        }

        if (! File::isDirectory($path)) {
            return [];
        }

        $finder = Finder::create()
            ->files()
            ->in($path)
            ->exclude('node_modules')
            ->ignoreUnreadableDirs()
            ->name(array_map(fn (string $extension) => "*.{$extension}", self::EXTENSIONS))
            ->sortByName();

        return array_map(fn ($file) => $file->getPathname(), iterator_to_array($finder, false));
    }

    private static function relative(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        $base = rtrim(str_replace('\\', '/', base_path()), '/').'/';

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }

    private static function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/') || preg_match('/^[a-z]:[\\\\\/]/i', $path) === 1;
    }
}
