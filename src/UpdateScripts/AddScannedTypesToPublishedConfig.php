<?php

namespace KeyAgency\AssetUsage\UpdateScripts;

use Illuminate\Support\Facades\File;
use KeyAgency\AssetUsage\UpdateScripts\Concerns\InsertsIntoConfig;
use Statamic\UpdateScripts\UpdateScript;

/**
 * Adds the scanned types this release introduced to a published config.
 *
 * Laravel merges `scanned_types` as a whole, so a config published before these
 * types existed leaves them switched off, silently, with the only symptom
 * being assets reported as unused. Nothing else in the file is touched: a type
 * that is already listed keeps whatever value it has, so a site that switched
 * one off stays that way.
 */
class AddScannedTypesToPublishedConfig extends UpdateScript
{
    use InsertsIntoConfig;

    /**
     * The types added in this release. Deliberately a fixed list rather than
     * `Settings::SCANNABLE_TYPES`: a type that existed before could have been
     * left out on purpose, and these could not.
     */
    private const ADDED_TYPES = [
        'collection_cascades',
        'taxonomy_cascades',
        'addon_settings',
        'blueprints',
    ];

    public function shouldUpdate($newVersion, $oldVersion): bool
    {
        return $this->isUpdatingTo('1.1.0');
    }

    public function update(): void
    {
        if (! File::exists($path = config_path('statamic/asset-usage.php'))) {
            return;
        }

        $config = File::get($path);

        if (! $missing = $this->missingFrom($config)) {
            return;
        }

        if (! $patched = $this->appendScannedTypes($config, $missing)) {
            $this->console()->warn(sprintf(
                'Asset Usage could not find the `scanned_types` array in %s. Add these keys yourself, or nothing of theirs is scanned: %s.',
                $path,
                implode(', ', $missing)
            ));

            return;
        }

        File::put($path, $patched);

        $this->console()->info(sprintf(
            'Asset Usage added %s to `scanned_types` in your published config. Set any of them to false to leave that source out, then refresh the usage data with `php please asset-usage:index`.',
            implode(', ', $missing)
        ));
    }

    /**
     * @return string[]
     */
    private function missingFrom(string $config): array
    {
        return array_values(array_filter(
            self::ADDED_TYPES,
            fn (string $type) => preg_match("/'{$type}'\s*=>/", $config) !== 1
        ));
    }
}
