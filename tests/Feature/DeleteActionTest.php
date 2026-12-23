<?php

namespace KeyAgency\AssetUsage\Tests\Feature;

use Illuminate\Support\Facades\Storage;
use KeyAgency\AssetUsage\Actions\DeleteAsset;
use KeyAgency\AssetUsage\Tests\TestCase;
use KeyAgency\AssetUsage\Usage\IndexBuilder;
use KeyAgency\AssetUsage\Usage\IndexStore;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Action;
use Statamic\Facades\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Nav;
use Statamic\Facades\Site;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;

class DeleteActionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->makeContainer('assets', ['img/used.jpg', 'img/unused.jpg', 'docs/a.pdf']);
        $this->makeEntry('home', ['title' => 'Home | Start', 'hero' => 'img/used.jpg']);
        $this->superUser();
        (new IndexBuilder(new IndexStore))->build();
    }

    private function action(...$items): array
    {
        return Action::get('delete')->items(collect($items))->toArray();
    }

    private function warning(...$items): ?array
    {
        return $this->action(...$items)['usage'];
    }

    private function runOn(array $selections, string $route = 'assets.actions.run')
    {
        return $this->actingAs($this->superUser())->postJson(cp_route($route), ['action' => 'delete', 'selections' => $selections, 'values' => []]);
    }

    #[Test]
    public function it_replaces_statamics_delete_action()
    {
        $this->assertInstanceOf(DeleteAsset::class, Action::get('delete'));
        $this->assertCount(1, Action::all()->filter(fn ($action) => $action->handle() === 'delete'));
    }

    #[Test]
    public function it_lists_where_an_asset_is_still_used_with_the_kind_of_content()
    {
        $action = $this->action(Asset::find('assets::img/used.jpg'));

        $this->assertSame('asset-usage-delete-warning', $action['component']);
        $this->assertSame([
            'text' => 'This asset is still used in 1 place:',
            'items' => [['title' => 'Home | Start', 'type' => 'Pages']],
            'more' => null,
            'blocked' => null,
        ], $action['usage']);

        $this->assertNull($this->action(Asset::find('assets::img/unused.jpg'))['component']);
        $this->assertNull($this->warning(Asset::find('assets::img/unused.jpg')));
    }

    #[Test]
    public function it_names_the_taxonomy_of_a_term_and_the_type_of_anything_else()
    {
        Taxonomy::make('topics')->title('Topics')->save();
        Term::make('hiking')->taxonomy('topics')->data(['title' => 'Hiking', 'image' => 'img/used.jpg'])->save();
        Nav::make('main')->title('Main menu')->save();
        Nav::find('main')->makeTree(Site::default()->handle(), [['id' => 'a', 'title' => 'A', 'url' => '/assets/img/used.jpg']])->save();

        $items = collect($this->warning(Asset::find('assets::img/used.jpg'))['items'])->pluck('type', 'title')->all();

        $this->assertEqualsCanonicalizing(['Home | Start' => 'Pages', 'Hiking' => 'Topics', 'Main menu' => 'Navigation'], $items);
    }

    #[Test]
    public function it_names_the_site_when_there_are_several()
    {
        $this->setSites([
            Site::default()->handle() => ['url' => '/', 'locale' => 'en', 'name' => 'English'],
            'nl' => ['url' => '/nl/', 'locale' => 'nl', 'name' => 'Dutch'],
        ]);

        $this->assertSame('Pages, English', $this->warning(Asset::find('assets::img/used.jpg'))['items'][0]['type']);
    }

    #[Test]
    public function it_lists_an_item_once_and_says_how_many_more_there_are()
    {
        foreach (range(1, 6) as $number) {
            $this->makeEntry("post-{$number}", ['title' => "Post {$number}", 'hero' => 'img/used.jpg', 'thumb' => 'img/used.jpg'], 'posts');
        }

        $usage = $this->warning(Asset::find('assets::img/used.jpg'));

        $this->assertSame('This asset is still used in 13 places:', $usage['text']);
        $this->assertSame(['Home | Start', 'Post 1', 'Post 2', 'Post 3', 'Post 4'], array_column($usage['items'], 'title'));
        $this->assertSame('and 4 more', $usage['more']);
        $this->assertSame(['Pages', 'Posts, 2×'], [$usage['items'][0]['type'], $usage['items'][1]['type']]);
    }

    #[Test]
    public function it_names_the_used_assets_in_a_selection_or_a_folder()
    {
        $expected = [
            'text' => '1 of these assets is still used:',
            'items' => [['title' => 'img/used.jpg', 'type' => null]],
            'more' => null,
            'blocked' => null,
        ];

        $this->assertSame($expected, $this->warning(Asset::find('assets::img/used.jpg'), Asset::find('assets::img/unused.jpg')));
        $this->assertSame($expected, $this->warning(AssetContainer::findByHandle('assets')->assetFolder('img')));
        $this->assertNull($this->warning(AssetContainer::findByHandle('assets')->assetFolder('docs')));
    }

    #[Test]
    public function it_says_nothing_without_usage_data_or_when_switched_off()
    {
        config(['statamic.asset-usage.assets_in_use' => 'allow']);
        $this->assertNull($this->warning(Asset::find('assets::img/used.jpg')));

        config(['statamic.asset-usage.assets_in_use' => 'warn']);
        (new IndexStore)->delete();
        $this->assertNull($this->warning(Asset::find('assets::img/used.jpg')));
    }

    #[Test]
    public function other_items_keep_statamics_own_warning()
    {
        $action = $this->action(Collection::findByHandle('pages'));

        $this->assertStringContainsString('This will delete the collection', $action['warningText']);
        $this->assertNull($action['component']);
    }

    #[Test]
    public function an_asset_in_use_is_still_deleted_when_it_only_warns()
    {
        $this->runOn(['assets::img/used.jpg'])->assertOk()->assertJson(['success' => true]);

        Storage::disk('assets')->assertMissing('img/used.jpg');
    }

    #[Test]
    public function blocking_refuses_the_whole_selection()
    {
        config(['statamic.asset-usage.assets_in_use' => 'block']);

        $this->runOn(['assets::img/used.jpg', 'assets::img/unused.jpg'])
            ->assertJson(['success' => false, 'message' => '1 of these assets is still used: img/used.jpg. Assets that are still used cannot be deleted.']);

        Storage::disk('assets')->assertExists('img/used.jpg');
        Storage::disk('assets')->assertExists('img/unused.jpg');

        $this->runOn(['assets::img/unused.jpg'])->assertJson(['success' => true]);
        Storage::disk('assets')->assertMissing('img/unused.jpg');
    }

    /** Statamic shows the message as HTML before 6.44.3. */
    #[Test]
    public function the_refusal_names_the_places_without_html()
    {
        config(['statamic.asset-usage.assets_in_use' => 'block']);
        $this->makeEntry('home', ['title' => '<img src=x>', 'hero' => 'img/unused.jpg']);

        $this->runOn(['assets::img/unused.jpg'])
            ->assertJson(['message' => 'This asset is still used in 1 place: img src=x (Pages). Assets that are still used cannot be deleted.']);
    }

    /** It reads the content itself, so it works before the first build as well. */
    #[Test]
    public function blocking_does_not_depend_on_the_index()
    {
        config(['statamic.asset-usage.assets_in_use' => 'block']);
        (new IndexStore)->delete();

        $this->runOn(['assets::img/used.jpg'])->assertJson(['success' => false]);
        Storage::disk('assets')->assertExists('img/used.jpg');
    }

    #[Test]
    public function blocking_covers_a_folder_that_holds_an_asset_in_use()
    {
        config(['statamic.asset-usage.assets_in_use' => 'block']);

        $this->actingAs($this->superUser())->postJson(cp_route('assets.folders.actions.run', 'assets'), ['action' => 'delete', 'selections' => ['img'], 'values' => [], 'context' => ['container' => 'assets']])
            ->assertJson(['success' => false]);

        Storage::disk('assets')->assertExists('img/used.jpg');
        Storage::disk('assets')->assertExists('img/unused.jpg');
    }
}
