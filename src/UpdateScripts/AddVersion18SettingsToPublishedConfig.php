<?php

namespace KeyAgency\AssetUsage\UpdateScripts;

use Illuminate\Support\Facades\File;
use KeyAgency\AssetUsage\UpdateScripts\Concerns\InsertsIntoConfig;
use Statamic\UpdateScripts\UpdateScript;

/**
 * Adds what this release introduced to a published config. `Settings` has a
 * fallback for each setting, so those are added only to show that they exist.
 * `templates` has none: `scanned_types` is read as the complete set, so without
 * the key templates would stay unread.
 */
class AddVersion18SettingsToPublishedConfig extends UpdateScript
{
    use InsertsIntoConfig;

    private const SETTINGS = [
        'template_paths' => <<<'PHP'
    /*
    |--------------------------------------------------------------------------
    | Templates
    |--------------------------------------------------------------------------
    |
    | The folders and files that are read for `templates` in `scanned_types`,
    | relative to the project or absolute. HTML, PHP, CSS, SCSS, JavaScript, Vue
    | and similar files in them count as places an asset is used. Folders named
    | node_modules are skipped.
    |
    | Add 'app' when PHP classes refer to assets as well.
    |
    */

    'template_paths' => ['resources'],

PHP,
        'trash_days' => <<<'PHP'
    /*
    |--------------------------------------------------------------------------
    | Trash
    |--------------------------------------------------------------------------
    |
    | How many days a file deleted from the Tools page or with `php please
    | asset-usage:unused --delete` can be restored from the Log. It is kept in
    | storage/statamic/asset-usage/trash until then, so it still takes up disk
    | space on the server. 0 deletes files right away, null keeps them forever.
    |
    | Assets deleted elsewhere, such as in Statamic's asset browser, do not go
    | through the trash.
    |
    */

    'trash_days' => 30,

PHP,
        'assets_in_use' => <<<'PHP'
    /*
    |--------------------------------------------------------------------------
    | Deleting Assets In Use
    |--------------------------------------------------------------------------
    |
    | What happens when someone deletes an asset that is still used, or a folder
    | holding one, in Statamic's own asset browser or asset editor:
    |
    | - warn: the confirmation names where the asset is used.
    | - block: the same, and the deletion is refused. For everyone.
    | - allow: Statamic's own behaviour.
    |
    */

    'assets_in_use' => 'warn',

PHP,
    ];

    public function shouldUpdate($newVersion, $oldVersion): bool
    {
        return $this->isUpdatingTo('1.8.0');
    }

    public function update(): void
    {
        if (! File::exists($path = config_path('statamic/asset-usage.php'))) {
            return;
        }

        $config = File::get($path);
        $added = [];
        $failed = [];

        // Without `scanned_types` in the config everything is scanned already.
        if (preg_match("/'scanned_types'\s*=>/", $config) === 1 && preg_match("/'templates'\s*=>/", $config) !== 1) {
            if ($patched = $this->appendScannedTypes($config, ['templates'])) {
                $config = $patched;
                $added[] = '`templates`';
            } else {
                $this->console()->warn(sprintf(
                    'Asset Usage could not find the `scanned_types` array in %s. Add `templates` to it yourself, or templates are not scanned.',
                    $path
                ));
            }
        }

        foreach (self::SETTINGS as $key => $block) {
            if (preg_match("/'{$key}'\s*=>/", $config) === 1) {
                continue;
            }

            if (! $patched = $this->appendSetting($config, $block)) {
                $failed[] = "`{$key}`";

                continue;
            }

            $config = $patched;
            $added[] = "`{$key}`";
        }

        if ($failed) {
            $this->console()->warn(sprintf(
                'Asset Usage could not find where %s returns its settings, so these were not added: %s. The addon uses its own defaults for them; copy a setting over from the addon to change it.',
                $path,
                implode(', ', $failed)
            ));
        }

        if ($added) {
            File::put($path, $config);

            $this->console()->info(sprintf('Asset Usage added %s to your published config.', implode(' and ', $added)));
        }
    }
}
