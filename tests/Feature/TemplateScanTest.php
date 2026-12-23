<?php

namespace KeyAgency\AssetUsage\Tests\Feature;

use Illuminate\Support\Facades\File;
use KeyAgency\AssetUsage\Support\Settings;
use KeyAgency\AssetUsage\Tests\TestCase;
use KeyAgency\AssetUsage\Usage\Containers;
use KeyAgency\AssetUsage\Usage\FreshUsages;
use KeyAgency\AssetUsage\Usage\IndexBuilder;
use KeyAgency\AssetUsage\Usage\IndexStore;
use KeyAgency\AssetUsage\Usage\Items;
use KeyAgency\AssetUsage\Usage\Usage;
use KeyAgency\AssetUsage\Usage\UsageIndex;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Asset;

class TemplateScanTest extends TestCase
{
    private const DIRECTORY = 'resources/asset-usage-templates';

    protected function setUp(): void
    {
        parent::setUp();

        File::deleteDirectory(base_path(self::DIRECTORY));

        $this->makeContainer('assets', ['img/logo.svg', 'img/My photo.jpg', 'hero.jpg', 'unused.jpg']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(base_path(self::DIRECTORY));

        parent::tearDown();
    }

    private function template(string $path, string $contents): string
    {
        File::ensureDirectoryExists(dirname($full = base_path(self::DIRECTORY.'/'.$path)));
        File::put($full, $contents);

        return self::DIRECTORY.'/'.$path;
    }

    private function build(): UsageIndex
    {
        return (new IndexBuilder(new IndexStore))->build();
    }

    public static function references(): array
    {
        return [
            'url in html' => ['home.antlers.html', '<img src="/assets/img/logo.svg" alt="">', 'img/logo.svg'],
            'absolute url' => ['home.antlers.html', '<img src="{{ config:app:url }}/assets/img/logo.svg">', 'img/logo.svg'],
            'glide with a url' => ['home.antlers.html', "{{ glide src='/assets/img/logo.svg' width='100' }}", 'img/logo.svg'],
            'glide with an id' => ['home.antlers.html', '{{ glide:generate id="assets::img/logo.svg" }}', 'img/logo.svg'],
            'glide with a path' => ['home.antlers.html', '{{ glide path="img/logo.svg" }}', 'img/logo.svg'],
            'asset helper' => ['home.blade.php', "<img src=\"{{ asset('assets/img/logo.svg') }}\">", 'img/logo.svg'],
            'public path' => ['home.blade.php', "{!! file_get_contents(public_path('assets/img/logo.svg')) !!}", 'img/logo.svg'],
            'facade' => ['home.blade.php', "@php(\$logo = Asset::find('assets::img/logo.svg'))", 'img/logo.svg'],
            'container and path' => ['home.blade.php', "AssetContainer::find('assets')->asset('img/logo.svg')", 'img/logo.svg'],
            'path in a nested quote' => ['home.blade.php', "<x-image src=\"{{ image('img/logo.svg') }}\" />", 'img/logo.svg'],
            'encoded file name' => ['home.antlers.html', '<img src="/assets/img/My%20photo.jpg">', 'img/My photo.jpg'],
            'css without quotes' => ['site.css', '.hero { background: url(/assets/hero.jpg) no-repeat }', 'hero.jpg'],
            'scss without a leading slash' => ['scss/site.scss', '.hero { background: url(assets/hero.jpg) }', 'hero.jpg'],
            'javascript' => ['js/site.js', 'const hero = `/assets/hero.jpg?v=2`', 'hero.jpg'],
            'vue' => ['js/Hero.vue', '<template><img src="/assets/hero.jpg"></template>', 'hero.jpg'],
        ];
    }

    #[Test]
    #[DataProvider('references')]
    public function an_asset_in_a_template_counts_as_used(string $file, string $contents, string $asset)
    {
        $this->template($file, $contents);

        $index = $this->build();

        $this->assertSame(["assets::{$asset}"], $index->usedAssetIds());
    }

    /** Also when plain URLs in text fields are switched off: in a template they are the normal way to refer to a file. */
    #[Test]
    public function urls_in_templates_do_not_depend_on_scan_urls()
    {
        config(['statamic.asset-usage.scan_urls' => false]);
        $this->template('home.antlers.html', '<img src="/assets/img/logo.svg">');

        $this->assertTrue($this->build()->isUsed('assets::img/logo.svg'));
    }

    #[Test]
    public function the_usage_names_the_file_and_the_lines()
    {
        $path = $this->template('home.antlers.html', "<header>\r\n<img src=\"/assets/hero.jpg\">\r\n</header>\n<img src=\"/assets/hero.jpg\">");

        $usages = $this->build()->for('assets::hero.jpg');

        $this->assertSame([['template', $path, '2'], ['template', $path, '4']], array_map(fn (Usage $usage) => [$usage->type, $usage->title, $usage->field], $usages));
        $this->assertNull($usages[0]->editUrl);
        $this->assertSame('Template', $usages[0]->toDisplayArray()['type_label']);
    }

    #[Test]
    public function something_that_only_looks_like_a_reference_does_not_count()
    {
        $this->template('home.antlers.html', "<img src=\"/other-assets.example/hero.jpg\">\n<p>hero.jpg</p>\n<img src=\"/assets/missing.jpg\">\n<img src=\"myassets/hero.jpg\">");

        $this->assertSame([], $this->build()->usedAssetIds());
    }

    #[Test]
    public function other_files_and_installed_packages_are_not_read()
    {
        $this->template('data.yaml', 'hero: /assets/hero.jpg');
        $this->template('node_modules/package/index.js', '"/assets/hero.jpg"');

        $this->assertSame([], $this->build()->usedAssetIds());
    }

    #[Test]
    public function the_folders_come_from_the_config()
    {
        $this->template('one/a.html', '/assets/hero.jpg');
        $this->template('two/b.html', '/assets/img/logo.svg');

        config(['statamic.asset-usage.template_paths' => [self::DIRECTORY.'/one', base_path(self::DIRECTORY.'/one'), self::DIRECTORY.'/two/b.html', 'missing-folder']]);

        $index = $this->build();

        $this->assertEqualsCanonicalizing(['assets::hero.jpg', 'assets::img/logo.svg'], $index->usedAssetIds());
        $this->assertSame(1, $index->countFor('assets::hero.jpg'));
        $this->assertCount(2, iterator_to_array((new Items(Containers::make()))->templates(), false));
    }

    #[Test]
    public function they_can_be_switched_off_and_doing_so_makes_the_index_out_of_date()
    {
        $this->template('home.antlers.html', '<img src="/assets/hero.jpg">');
        $this->build();
        $this->assertFalse((new IndexStore)->isStale());

        config(['statamic.asset-usage.template_paths' => ['resources/views']]);
        $this->assertTrue((new IndexStore)->isStale());

        config(['statamic.asset-usage.template_paths' => ['resources'], 'statamic.asset-usage.scanned_types.templates' => false]);
        $this->assertTrue((new IndexStore)->isStale());
        $this->assertFalse($this->build()->isUsed('assets::hero.jpg'));
    }

    /** A deploy changes templates without an event, so a deletion has to look for itself. */
    #[Test]
    public function a_template_changed_since_the_index_was_built_stops_a_deletion()
    {
        $this->assertFalse($this->build()->isUsed('assets::hero.jpg'));

        $this->template('home.antlers.html', '<img src="/assets/hero.jpg">');

        $this->assertTrue(FreshUsages::of(['assets::hero.jpg'])->isUsed('assets::hero.jpg'));
        $this->artisan('statamic:asset-usage:unused', ['--delete' => true, '--force' => true]);
        $this->assertNotNull(Asset::find('assets::hero.jpg'));
    }

    #[Test]
    public function the_shipped_config_reads_resources()
    {
        $this->assertSame(['resources'], Settings::templatePaths());
        $this->assertTrue(Settings::scans('templates'));
    }
}
