<?php

namespace KeyAgency\AssetUsage\Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use KeyAgency\AssetUsage\Missing\MissingFiles;
use KeyAgency\AssetUsage\Support\Defaults;
use KeyAgency\AssetUsage\Tests\TestCase;
use KeyAgency\AssetUsage\Usage\Containers;
use KeyAgency\AssetUsage\Usage\Items;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Entry;
use Statamic\Facades\Role;
use Statamic\Facades\User;

class MissingFilesTest extends TestCase
{
    private const TEMPLATES = 'missing-files-test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['statamic.asset-usage.template_paths' => [self::TEMPLATES]]);
        File::deleteDirectory(base_path(self::TEMPLATES));
        $this->makeContainer('assets', ['here.jpg', 'img/My photo (1).jpg', 'a&b.jpg', 'img/a#b.jpg']);

        $image = ['handle' => 'image', 'field' => ['type' => 'assets', 'container' => 'assets', 'max_files' => 1]];
        $sets = ['main' => ['display' => 'Main', 'sets' => ['photo' => ['display' => 'Photo', 'fields' => [$image]]]]];

        Blueprint::make('pages')->setNamespace('collections.pages')->setContents(['tabs' => ['main' => ['sections' => [['fields' => [
            $image,
            ['handle' => 'gallery', 'field' => ['type' => 'assets', 'container' => 'assets']],
            ['handle' => 'rows', 'field' => ['type' => 'grid', 'fields' => [$image]]],
            ['handle' => 'blocks', 'field' => ['type' => 'replicator', 'sets' => $sets]],
            ['handle' => 'group', 'field' => ['type' => 'group', 'fields' => [$image]]],
            ['handle' => 'bard', 'field' => ['type' => 'bard', 'container' => 'assets', 'sets' => $sets]],
            ['handle' => 'link', 'field' => ['type' => 'link', 'container' => 'assets']],
            ['handle' => 'text', 'field' => ['type' => 'textarea']],
        ]]]]]])->save();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(base_path(self::TEMPLATES));

        parent::tearDown();
    }

    /** @return array<string, string[]> asset id => fields */
    private function missing(): array
    {
        $found = [];

        foreach ((new MissingFiles)->scan([], 60)['found'] as ['id' => $id, 'usage' => $usage]) {
            $found[$id][] = $usage->field;
        }

        return $found;
    }

    public static function broken(): array
    {
        $set = ['type' => 'photo', 'image' => 'gone.jpg'];

        return [
            'assets field' => [['image' => 'gone.jpg'], 'image'],
            'assets field with more files' => [['gallery' => ['here.jpg', 'gone.jpg']], 'gallery.1'],
            'grid' => [['rows' => [['image' => 'here.jpg'], ['image' => 'gone.jpg']]], 'rows.1.image'],
            'replicator' => [['blocks' => [$set]], 'blocks.0.image'],
            'group' => [['group' => ['image' => 'gone.jpg']], 'group.image'],
            'bard set' => [['bard' => [['type' => 'set', 'attrs' => ['values' => $set]]]], 'bard.0.attrs.values.image'],
            'bard image' => [['bard' => [['type' => 'image', 'attrs' => ['src' => 'asset::assets::gone.jpg']]]], 'bard.0.attrs.src'],
            'link field' => [['link' => 'asset::assets::gone.jpg'], 'link'],
            'link with a fragment' => [['link' => 'asset::assets::gone.jpg#page=2'], 'link'],
            'bard link with a query' => [['bard' => [['marks' => [['attrs' => ['href' => 'statamic://asset::assets::gone.jpg?v=1#top']]]]]], 'bard.0.marks.0.attrs.href'],
            'markdown' => [['text' => 'See [this](statamic://asset::assets::gone.jpg) file.'], 'text'],
            'url' => [['text' => '<img src="/assets/gone.jpg?v=2">'], 'text'],
            'url at the end of a sentence' => [['text' => 'It is at /assets/gone.jpg.'], 'text'],
        ];
    }

    #[Test]
    #[DataProvider('broken')]
    public function it_finds_references_to_a_file_that_is_gone(array $data, string $field)
    {
        $this->makeEntry('home', $data);

        $this->assertSame(['assets::gone.jpg' => [$field]], $this->missing());
    }

    #[Test]
    public function names_with_spaces_and_brackets_are_shown_whole()
    {
        $this->makeEntry('home', ['image' => 'img/Old photo (2).jpg', 'link' => 'asset::assets::img/Old photo (3).jpg', 'text' => '<img src="/assets/img/Old%20photo.jpg">']);

        $this->assertEqualsCanonicalizing(
            ['assets::img/Old photo (2).jpg', 'assets::img/Old photo (3).jpg', 'assets::img/Old photo.jpg'],
            array_keys($this->missing())
        );
    }

    public static function fine(): array
    {
        return [
            'existing files' => [['image' => 'here.jpg', 'gallery' => ['img/My photo (1).jpg'], 'link' => 'asset::assets::here.jpg']],
            'existing file in a url' => [['text' => '<img src="/assets/here.jpg?v=2"> /assets/img/My%20photo%20(1).jpg']],
            'fragment after a link' => [['link' => 'asset::assets::here.jpg#page=2', 'text' => 'statamic://asset::assets::here.jpg?v=1']],
            'hash in a file name' => [['link' => 'asset::assets::img/a#b.jpg']],
            'html entity' => [['text' => '<img src="/assets/a&amp;b.jpg">']],
            'another site' => [['text' => 'https://example.org/assets/gone.jpg']],
            'a longer path' => [['text' => '/old/assets/gone.jpg']],
            'a page' => [['text' => '/assets/about']],
            'plain text that looks like a path' => [['text' => 'gone.jpg', 'unknown' => 'img/gone.jpg']],
            'empty values' => [['image' => null, 'gallery' => [], 'rows' => null, 'blocks' => [], 'bard' => 'Text', 'link' => '']],
        ];
    }

    #[Test]
    #[DataProvider('fine')]
    public function it_reports_nothing_else(array $data)
    {
        $this->makeEntry('home', $data);

        $this->assertSame([], $this->missing());
    }

    #[Test]
    public function a_file_that_is_on_the_disk_is_not_missing()
    {
        $this->makeEntry('home', ['text' => '/assets/.hidden/file.jpg']);
        Storage::disk('assets')->put('.hidden/file.jpg', 'contents');

        $this->assertSame([], $this->missing());
    }

    #[Test]
    public function references_to_a_container_that_is_not_enabled_are_left_out()
    {
        $this->makeContainer('private', [], '/private');
        config(['statamic.asset-usage.containers' => ['assets']]);
        $this->makeEntry('home', ['link' => 'asset::private::gone.jpg']);

        $this->assertSame([], $this->missing());

        AssetContainer::findByHandle('private')->delete();

        $this->assertSame(['private::gone.jpg' => ['link']], $this->missing());
    }

    #[Test]
    public function plain_urls_in_content_follow_the_setting()
    {
        config(['statamic.asset-usage.scan_urls' => false]);
        $this->makeEntry('home', ['text' => '/assets/gone.jpg', 'image' => 'also-gone.jpg']);

        $this->assertSame(['assets::also-gone.jpg' => ['image']], $this->missing());
    }

    #[Test]
    public function it_reads_templates_and_skips_paths_they_put_together()
    {
        File::ensureDirectoryExists(base_path(self::TEMPLATES));
        File::put(base_path(self::TEMPLATES.'/home.antlers.html'), implode("\n", [
            '<img src="/assets/here.jpg">',
            '<img src="/assets/gone.jpg">',
            '<img src="/assets/{{ slug }}.jpg">',
            '<img src="/assets/photo-{{ slug }}.jpg">',
            'const a = `/assets/${name}.png`, b = "/assets/" + name + ".png"',
            '{{ glide:generate src="assets::also-gone.jpg" }}',
            '{{# asset::container::path.jpg #}}',
        ]));

        $this->assertSame(['assets::gone.jpg' => ['2'], 'assets::also-gone.jpg' => ['6']], $this->missing());
    }

    #[Test]
    public function globals_terms_and_users_are_read_as_well()
    {
        $this->makeBlueprint(null, 'user', ['avatar' => '']);
        tap(User::make()->email('a@example.com')->set('avatar', 'gone.jpg'))->save();

        $this->assertSame(['assets::gone.jpg' => ['avatar']], $this->missing());
    }

    #[Test]
    public function a_scan_stops_in_time_and_goes_on_where_it_was()
    {
        foreach (['one', 'two', 'three'] as $slug) {
            $this->makeEntry($slug, ['image' => "{$slug}.jpg"]);
        }

        $total = (new MissingFiles)->scan([], 60)['done'];
        $from = [];
        $done = 0;
        $ids = [];

        do {
            $result = (new MissingFiles)->scan($from, 0);
            $ids = [...$ids, ...array_column($result['found'], 'id')];
            $this->assertSame(++$done, $result['done']);
            $from = $result['next'];
        } while ($from !== null);

        $this->assertSame($total, $done);
        $this->assertEqualsCanonicalizing(['assets::one.jpg', 'assets::two.jpg', 'assets::three.jpg'], $ids);
    }

    #[Test]
    public function a_scan_that_goes_on_does_not_load_what_was_read_before()
    {
        Defaults::$scanChunkSize = 2;

        foreach (range(1, 6) as $i) {
            $this->makeEntry("page-{$i}", ['image' => "{$i}.jpg"]);
        }

        $loaded = [];
        $items = (new Items(Containers::make()))->parts()[0];

        foreach ($items(3) as $position => $item) {
            $loaded[$position] = $item->title;
        }

        $this->assertSame([3, 4, 5], array_keys($loaded));
        $this->assertSame(array_slice($this->titles($items(0)), 3), array_values($loaded));
    }

    private function titles(iterable $items): array
    {
        return array_map(fn ($item) => $item->title, iterator_to_array($items, false));
    }

    #[Test]
    public function the_page_can_only_go_on_from_a_valid_place()
    {
        $this->makeEntry('home', ['image' => 'gone.jpg']);
        $scan = fn ($from) => $this->actingAs($this->superUser())->postJson(cp_route('asset-usage.missing.scan'), ['from' => $from]);

        $scan(['part' => 99, 'record' => 0, 'done' => 5])->assertOk()->assertJson(['found' => [], 'done' => 5, 'next' => null]);
        $scan(['part' => -1])->assertUnprocessable();
        $scan(['part' => 'x'])->assertUnprocessable();
        $scan('x')->assertUnprocessable();
    }

    #[Test]
    public function the_page_shows_where_each_missing_file_is_used_and_changes_nothing()
    {
        $entry = $this->makeEntry('home', ['title' => 'Home', 'image' => 'gone.jpg']);

        $response = $this->actingAs($this->superUser())->postJson(cp_route('asset-usage.missing.scan'), ['offset' => 0])->assertOk();

        $response->assertJson(['next' => null, 'found' => [[
            'id' => 'assets::gone.jpg',
            'path' => 'gone.jpg',
            'container_title' => 'Assets',
            'usage' => ['title' => 'Home', 'type_label' => 'Pages', 'field' => 'image'],
        ]]]);
        $this->assertSame('gone.jpg', Entry::find($entry->id())->get('image'));
    }

    #[Test]
    public function it_names_files_elsewhere_with_the_same_name()
    {
        $this->makeContainer('private', ['here.jpg'], '/private');
        $this->makeEntry('home', ['image' => 'old/here.jpg']);
        Role::make('limited')->permissions(['access cp', 'view asset usage', 'view assets assets'])->save();
        $user = tap(User::make()->email('limited@example.com')->assignRole('limited'))->save();

        $found = $this->actingAs($user)->postJson(cp_route('asset-usage.missing.scan'))->assertOk()->json('found');

        $this->assertSame(['here.jpg'], array_column($found[0]['elsewhere'], 'path'));
    }

    #[Test]
    public function the_scan_leaves_out_containers_the_user_cannot_view()
    {
        $this->makeEntry('home', ['image' => 'gone.jpg']);
        Role::make('limited')->permissions(['access cp', 'view asset usage'])->save();
        $user = tap(User::make()->email('limited@example.com')->assignRole('limited'))->save();

        $this->actingAs($user)->postJson(cp_route('asset-usage.missing.scan'))->assertOk()->assertJson(['found' => []]);

        Role::find('limited')->permissions(['access cp'])->save();
        $this->actingAs($user)->postJson(cp_route('asset-usage.missing.scan'))->assertForbidden();
        $this->actingAs($user)->getJson(cp_route('asset-usage.missing'))->assertForbidden();
    }
}
