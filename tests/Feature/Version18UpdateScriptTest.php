<?php

namespace KeyAgency\AssetUsage\Tests\Feature;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use KeyAgency\AssetUsage\Tests\TestCase;
use KeyAgency\AssetUsage\UpdateScripts\AddVersion18SettingsToPublishedConfig;
use PHPUnit\Framework\Attributes\Test;

class Version18UpdateScriptTest extends TestCase
{
    private function path(): string
    {
        return config_path('statamic/asset-usage.php');
    }

    private function publish(string $contents): void
    {
        File::ensureDirectoryExists(dirname($this->path()));
        File::put($this->path(), $contents);
    }

    private function runScript(): void
    {
        (new AddVersion18SettingsToPublishedConfig('keyagency/statamic-asset-usage'))->update();
    }

    #[Test]
    public function it_adds_the_settings_as_they_are_shipped()
    {
        $this->publish("<?php\n\nreturn [\n\n    'containers' => ['main']\n\n];\n");

        $this->runScript();

        $this->assertSame(['containers' => ['main'], 'template_paths' => ['resources'], 'trash_days' => 30, 'assets_in_use' => 'warn'], require $this->path());

        // The same comment blocks a freshly published config has.
        $shipped = File::get(__DIR__.'/../../config/asset-usage.php');

        foreach (['| Templates', '| Trash', '| Deleting Assets In Use'] as $heading) {
            preg_match('#    /\*(?:(?!\*/).)*'.preg_quote($heading, '#').'\n.*?\*/\n\n[^\n]+\n#s', $shipped, $block);
            $this->assertStringContainsString($block[0], File::get($this->path()));
        }
    }

    #[Test]
    public function it_leaves_a_setting_that_is_already_there_alone()
    {
        $this->publish("<?php\n\nreturn [\n    'trash_days' => null,\n];\n");

        $this->runScript();
        $once = File::get($this->path());
        $this->runScript();

        $this->assertSame(['trash_days' => null, 'template_paths' => ['resources'], 'assets_in_use' => 'warn'], require $this->path());
        $this->assertSame($once, File::get($this->path()));
    }

    /** Laravel merges `scanned_types` as a whole, so without the key templates would stay unread. */
    #[Test]
    public function it_switches_templates_on_in_the_scanned_types()
    {
        $this->publish("<?php\n\nreturn [\n    'scanned_types' => [\n        'entries' => true,\n        'users' => false\n    ],\n];\n");

        $this->runScript();
        $once = File::get($this->path());
        $this->runScript();

        $this->assertSame(['entries' => true, 'users' => false, 'templates' => true], (require $this->path())['scanned_types']);
        $this->assertSame($once, File::get($this->path()));
    }

    #[Test]
    public function it_leaves_templates_off_when_they_were_switched_off()
    {
        $this->publish("<?php\n\nreturn [\n    'scanned_types' => [\n        'templates' => false,\n    ],\n];\n");

        $this->runScript();

        $this->assertSame(['templates' => false], (require $this->path())['scanned_types']);
    }

    #[Test]
    public function it_names_every_setting_it_could_not_add()
    {
        $this->publish($config = "<?php\n\nreturn array_merge([], ['containers' => null]);\n");
        $console = $this->mock(Command::class);
        $console->shouldReceive('warn')->once()->withArgs(
            fn (string $text) => str_contains($text, '`template_paths`, `trash_days`, `assets_in_use`')
        );

        (new AddVersion18SettingsToPublishedConfig('keyagency/statamic-asset-usage', $console))->update();

        $this->assertSame($config, File::get($this->path()));
    }

    #[Test]
    public function it_does_nothing_without_a_published_config()
    {
        $this->runScript();

        $this->assertFalse(File::exists($this->path()));
    }
}
