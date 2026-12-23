<?php

namespace KeyAgency\AssetUsage\UpdateScripts\Concerns;

use PhpToken;

trait InsertsIntoConfig
{
    /**
     * Inserts lines before the one at $index, the line that closes the array
     * they go into. PHP allows a comma after the last entry but doesn't
     * require one, so a hand-edited config may end without it; the entry
     * above gets one first, or the result would not parse.
     *
     * @param  string[]  $lines
     * @param  string[]  $insert
     */
    private function insertBefore(array $lines, int $index, array $insert): string
    {
        $head = $this->withTrailingComma(implode("\n", array_slice($lines, 0, $index)));

        return implode("\n", [$head, ...$insert, ...array_slice($lines, $index)]);
    }

    /**
     * Adds a setting, comment block and all, as the last one in the file.
     *
     * @return string|null null when the array `return [` opens isn't closed on a line of its own
     */
    private function appendSetting(string $config, string $block): ?string
    {
        $lines = explode("\n", $config);

        for ($i = count($lines) - 1; $i >= 0; $i--) {
            if (preg_match('/^\];\s*$/', $lines[$i]) === 1) {
                return $this->insertBefore($lines, $i, explode("\n", $block));
            }
        }

        return null;
    }

    /**
     * Adds types to `scanned_types`, just before the array closes, so the
     * existing entries and everything around them stay exactly as they were.
     *
     * @param  string[]  $missing
     * @return string|null null when the array can't be located
     */
    private function appendScannedTypes(string $config, array $missing): ?string
    {
        $lines = explode("\n", $config);

        $start = $this->lineMatching($lines, "/'scanned_types'\s*=>\s*\[\s*$/", 0);

        if ($start === null) {
            return null;
        }

        $end = $this->lineMatching($lines, '/^\s*\],\s*$/', $start + 1);

        if ($end === null) {
            return null;
        }

        // Match the indentation of the entries already in there.
        $indent = str_repeat(' ', strlen($lines[$end]) - strlen(ltrim($lines[$end])) + 4);

        return $this->insertBefore($lines, $end, array_map(
            fn (string $type) => "{$indent}'{$type}' => true,",
            $missing
        ));
    }

    /**
     * @param  string[]  $lines
     */
    private function lineMatching(array $lines, string $pattern, int $from): ?int
    {
        for ($i = $from; $i < count($lines); $i++) {
            if (preg_match($pattern, $lines[$i]) === 1) {
                return $i;
            }
        }

        return null;
    }

    /** Adds a comma after the last token, unless that is one already or opens the array. */
    private function withTrailingComma(string $code): string
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($code), fn (PhpToken $token) => ! $token->isIgnorable()));
        $last = end($tokens);

        if (! $last || in_array($last->text, [',', '['], true)) {
            return $code;
        }

        return substr_replace($code, ',', $last->pos + strlen($last->text), 0);
    }
}
