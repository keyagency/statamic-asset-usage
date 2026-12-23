<?php

namespace KeyAgency\AssetUsage\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use KeyAgency\AssetUsage\Compression\PathReplacementFile;
use KeyAgency\AssetUsage\Duplicates\Duplicates;
use KeyAgency\AssetUsage\Duplicates\MergeFailed;
use KeyAgency\AssetUsage\Duplicates\Merger;
use KeyAgency\AssetUsage\Log\AssetLog;
use KeyAgency\AssetUsage\Support\Defaults;
use KeyAgency\AssetUsage\Support\FileLock;
use KeyAgency\AssetUsage\Tests\TestCase;
use KeyAgency\AssetUsage\Usage\IndexBuilder;
use KeyAgency\AssetUsage\Usage\IndexStore;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Events\AssetDeleting;
use Statamic\Events\AssetSaving;
use Statamic\Facades\Asset;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Nav;
use Statamic\Facades\Role;
use Statamic\Facades\Site;
use Statamic\Facades\User;

class DuplicatesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->makeContainer('assets');

        Blueprint::make('pages')->setNamespace('collections.pages')->setContents(['tabs' => ['main' => ['sections' => [['fields' => [
            ['handle' => 'hero', 'field' => ['type' => 'assets', 'container' => 'assets', 'max_files' => 1]],
            ['handle' => 'gallery', 'field' => ['type' => 'assets', 'container' => 'assets']],
            ['handle' => 'body', 'field' => ['type' => 'markdown', 'container' => 'assets']],
            ['handle' => 'plain', 'field' => ['type' => 'text']],
        ]]]]]])->save();
    }

    private function file(string $path, string $contents = 'same contents', array $data = [], string $container = 'assets')
    {
        Storage::disk($container)->put($path, $contents);

        return $this->makeAsset($container, $path, $data);
    }

    private function build(): void
    {
        (new IndexBuilder(new IndexStore))->build();
    }

    private function scan(array $data = [])
    {
        return $this->actingAs($this->superUser())->postJson(cp_route('asset-usage.duplicates.scan'), $data);
    }

    private function found(array $query = []): array
    {
        $this->scan(['restart' => true])->assertOk()->assertJson(['finished' => true]);

        return $this->getJson(cp_route('asset-usage.duplicates.list', $query))->assertOk()->json();
    }

    private function mergeFiles(string $keep, string $remove, $user = null)
    {
        return $this->actingAs($user ?? $this->superUser())->postJson(cp_route('asset-usage.duplicates.merge'), [
            'keep' => "assets::{$keep}",
            'remove' => "assets::{$remove}",
        ]);
    }

    private function userWith(array $permissions)
    {
        Role::make('limited')->permissions(['access cp', ...$permissions])->save();

        return tap(User::make()->email('limited@example.com')->assignRole('limited'))->save();
    }

    #[Test]
    public function it_groups_files_with_the_same_contents()
    {
        $this->file('a.pdf');
        $this->file('folder/a-1.pdf');
        $this->file('same-size.pdf', 'SAME CONTENTS');
        $this->file('other.pdf', 'something else entirely');
        $this->file('empty.txt', '');
        $this->file('empty-too.txt', '');
        $this->build();

        $result = $this->found();

        $this->assertCount(1, $result['data']);
        $this->assertSame(['a.pdf', 'folder/a-1.pdf'], collect($result['data'][0]['files'])->pluck('path')->sort()->values()->all());
        $this->assertSame(['groups' => 1, 'copies' => 1, 'bytes' => 13, 'unreadable' => 0], $result['totals']);
    }

    #[Test]
    public function files_in_different_containers_are_not_duplicates()
    {
        $this->makeContainer('documents', [], '/documents');
        $this->file('a.pdf');
        $this->file('a.pdf', 'same contents', [], 'documents');
        $this->build();

        $this->assertSame([], $this->found()['data']);
    }

    #[Test]
    public function a_replaced_file_is_read_again()
    {
        $this->file('a.pdf');
        Storage::disk('assets')->put('b.pdf', 'same contents');
        // In the past, because the version of a file is its size and its time in seconds.
        touch(Storage::disk('assets')->path('b.pdf'), time() - 60);
        $this->makeAsset('assets', 'b.pdf');
        $this->build();
        $this->assertCount(1, $this->found()['data']);

        File::put($path = storage_path('framework/testing/new.pdf'), 'SAME CONTENTS');
        Asset::find('assets::b.pdf')->reupload(new PathReplacementFile($path));

        $this->assertSame([], $this->found()['data']);
    }

    #[Test]
    public function a_scan_stops_in_time_and_goes_on_where_it_was()
    {
        foreach (['a', 'b', 'c'] as $name) {
            $this->file("{$name}.pdf");
        }

        $duplicates = new Duplicates;

        $this->assertSame(['done' => 1, 'total' => 3, 'finished' => false], $duplicates->scan(['assets'], 0));
        $this->assertSame(['done' => 2, 'total' => 3, 'finished' => false], $duplicates->scan(['assets'], 0));
        $this->assertSame(['done' => 3, 'total' => 3, 'finished' => true], $duplicates->scan(['assets'], 0));
    }

    #[Test]
    public function the_most_used_file_is_suggested_and_then_one_with_an_alt_text()
    {
        $this->file('a.jpg');
        $this->file('b.jpg');
        $this->file('c.jpg', 'other contents');
        $this->file('d.jpg', 'other contents', ['alt' => 'A photo']);
        $this->makeEntry('home', ['hero' => 'b.jpg']);
        $this->build();

        $this->assertEqualsCanonicalizing(['assets::b.jpg', 'assets::d.jpg'], collect($this->found()['data'])->pluck('keep')->all());
    }

    #[Test]
    public function the_shortest_path_is_suggested_when_nothing_else_differs()
    {
        foreach (['brochure-(1).pdf', 'brochure.pdf', 'a/brochure.pdf'] as $path) {
            Storage::disk('assets')->put($path, 'same contents');
            touch(Storage::disk('assets')->path($path), 1700000000);
            $this->makeAsset('assets', $path);
        }
        $this->build();

        $this->assertSame('assets::brochure.pdf', $this->found()['data'][0]['keep']);
    }

    #[Test]
    public function a_file_used_where_references_cannot_move_is_kept_and_says_so()
    {
        $this->file('a.jpg');
        $this->file('b.jpg');
        foreach (['one', 'two'] as $slug) {
            $this->makeEntry($slug, ['hero' => 'a.jpg']);
        }
        $nav = tap(Nav::make()->handle('main')->title('Main'))->save();
        $nav->makeTree(Site::default()->handle(), [['id' => 'x', 'title' => 'File', 'url' => '/assets/b.jpg']])->save();
        $this->build();

        $group = $this->found()['data'][0];
        $files = collect($group['files'])->keyBy('path');

        $this->assertSame('assets::b.jpg', $group['keep']);
        $this->assertNull($files['a.jpg']['blocker']);
        $this->assertStringContainsString('has to be changed by hand', $files['b.jpg']['blocker']);
    }

    #[Test]
    public function merging_moves_the_references_and_trashes_the_copy()
    {
        $this->file('a.jpg');
        $this->file('b.jpg');
        $entry = $this->makeEntry('home', [
            'hero' => 'b.jpg',
            'gallery' => ['c.jpg', 'b.jpg'],
            'body' => 'See [this](statamic://asset::assets::b.jpg).',
        ]);
        $this->build();

        $this->mergeFiles('a.jpg', 'b.jpg')->assertOk()->assertJson(['removed' => true]);

        $entry = Entry::find($entry->id());
        $this->assertSame('a.jpg', $entry->get('hero'));
        $this->assertSame(['c.jpg', 'a.jpg'], $entry->get('gallery'));
        $this->assertSame('See [this](statamic://asset::assets::a.jpg).', $entry->get('body'));

        Storage::disk('assets')->assertExists('a.jpg')->assertMissing('b.jpg');

        $index = (new IndexStore)->index();
        $this->assertSame(3, $index->countFor('assets::a.jpg'));
        $this->assertFalse($index->isUsed('assets::b.jpg'));

        $log = (new AssetLog)->entries(AssetLog::DELETED)[0];
        $this->assertSame('tools', $log['source']);
        $this->assertNotEmpty($log['trash']);
    }

    #[Test]
    public function a_copy_that_is_still_used_afterwards_stays()
    {
        $this->file('a.jpg');
        $this->file('b.jpg');
        $entry = $this->makeEntry('home', ['hero' => 'b.jpg', 'plain' => '/assets/b.jpg']);
        $this->build();

        $this->mergeFiles('a.jpg', 'b.jpg')->assertOk()->assertJson(['removed' => false]);

        $this->assertSame('a.jpg', Entry::find($entry->id())->get('hero'));
        Storage::disk('assets')->assertExists('b.jpg');
        $this->assertTrue((new IndexStore)->index()->isUsed('assets::a.jpg'));
        $this->assertSame(1, (new IndexStore)->index()->countFor('assets::b.jpg'));
    }

    #[Test]
    public function a_use_the_index_missed_keeps_the_copy()
    {
        $this->file('a.jpg');
        $this->file('b.jpg');
        $this->build();
        config(['statamic.asset-usage.auto_update' => false]);
        Event::fakeFor(fn () => $this->makeEntry('home', ['plain' => '/assets/b.jpg']));

        $this->mergeFiles('a.jpg', 'b.jpg')->assertOk()->assertJson(['removed' => false]);

        Storage::disk('assets')->assertExists('b.jpg');
    }

    #[Test]
    public function a_draft_never_loses_its_file()
    {
        config(['statamic.revisions.enabled' => true, 'statamic.revisions.path' => $path = storage_path('framework/testing/revisions')]);
        File::deleteDirectory($path);
        $this->file('a.jpg');
        $this->file('b.jpg');
        Collection::make('pages')->revisionsEnabled(true)->save();
        $entry = $this->makeEntry('home', ['title' => 'Home']);
        $draft = Entry::find($entry->id())->set('hero', 'b.jpg');
        $draft->makeWorkingCopy()->save();
        $this->build();
        $this->assertTrue((new IndexStore)->index()->isUsed('assets::b.jpg'));

        $removed = $this->mergeFiles('a.jpg', 'b.jpg')->assertOk()->json('removed');

        // Older versions of Statamic leave drafts alone, so there the copy has to stay.
        $hero = Entry::find($entry->id())->workingCopy()->attribute('data')['hero'];
        $this->assertSame($removed ? 'a.jpg' : 'b.jpg', $hero);
        $this->assertSame(! $removed, Storage::disk('assets')->exists('b.jpg'));
    }

    #[Test]
    public function details_the_kept_file_lacks_come_from_the_copy()
    {
        $this->file('a.jpg', data: ['title' => 'Mine']);
        $this->file('b.jpg', data: ['title' => 'Theirs', 'alt' => 'A photo']);
        $this->build();

        $this->mergeFiles('a.jpg', 'b.jpg')->assertOk();

        $this->assertEquals(['title' => 'Mine', 'alt' => 'A photo'], Asset::find('assets::a.jpg')->data()->all());
    }

    #[Test]
    public function nothing_changes_when_those_details_cannot_be_saved()
    {
        $this->file('a.jpg');
        $this->file('b.jpg', data: ['alt' => 'A photo']);
        $entry = $this->makeEntry('home', ['title' => 'Home', 'hero' => 'b.jpg']);
        $this->build();
        Event::listen(AssetSaving::class, fn () => false);

        $this->mergeFiles('a.jpg', 'b.jpg')
            ->assertStatus(409)
            ->assertJson(['message' => __('asset-usage::messages.errors.save_cancelled')]);

        Storage::disk('assets')->assertExists('b.jpg');
        $this->assertSame('b.jpg', Entry::find($entry->id())->get('hero'));
        $this->assertSame('A photo', Asset::find('assets::b.jpg')->get('alt'));
    }

    #[Test]
    public function a_decorative_image_does_not_take_over_an_alt_text()
    {
        $this->file('a.jpg', data: ['alt_decorative' => true]);
        $this->file('b.jpg', data: ['alt' => 'A photo']);
        $this->build();

        $this->mergeFiles('a.jpg', 'b.jpg')->assertOk();

        $this->assertEquals(['alt_decorative' => true], Asset::find('assets::a.jpg')->data()->all());
    }

    #[Test]
    public function files_that_are_no_longer_the_same_are_left_alone()
    {
        $this->file('a.jpg');
        $this->file('b.jpg');
        $entry = $this->makeEntry('home', ['hero' => 'b.jpg']);
        $this->build();
        $this->found();
        Storage::disk('assets')->put('b.jpg', 'SAME CONTENTS');

        $this->mergeFiles('a.jpg', 'b.jpg')->assertStatus(409);

        $this->assertSame('b.jpg', Entry::find($entry->id())->get('hero'));
        Storage::disk('assets')->assertExists('b.jpg');
    }

    #[Test]
    public function a_file_is_never_merged_with_itself()
    {
        $this->file('a.jpg');
        $this->build();

        $this->mergeFiles('a.jpg', 'a.jpg')->assertStatus(422);

        Storage::disk('assets')->assertExists('a.jpg');
    }

    #[Test]
    public function a_protected_copy_keeps_its_references_and_its_file()
    {
        config(['statamic.asset-usage.ignore' => ['b.*']]);
        $this->file('a.jpg');
        $this->file('b.jpg');
        $entry = $this->makeEntry('home', ['hero' => 'b.jpg']);
        $this->build();

        $this->mergeFiles('a.jpg', 'b.jpg')->assertStatus(409);

        $this->assertSame('b.jpg', Entry::find($entry->id())->get('hero'));
        Storage::disk('assets')->assertExists('b.jpg');
    }

    #[Test]
    public function nothing_is_merged_without_usage_data()
    {
        $this->file('a.jpg');
        $this->file('b.jpg');
        $this->superUser();
        (new IndexStore)->delete();

        $this->mergeFiles('a.jpg', 'b.jpg')->assertStatus(409);

        Storage::disk('assets')->assertExists('b.jpg');
    }

    #[Test]
    public function a_cancelled_deletion_is_reported()
    {
        $this->file('a.jpg');
        $this->file('b.jpg');
        $this->build();
        Event::listen(AssetDeleting::class, fn () => false);

        $this->mergeFiles('a.jpg', 'b.jpg')->assertOk()->assertJson(['removed' => false]);

        Storage::disk('assets')->assertExists('b.jpg');
    }

    #[Test]
    public function merging_needs_both_delete_permissions()
    {
        $this->file('a.jpg');
        $this->file('b.jpg');
        $user = $this->userWith(['view asset usage', 'delete duplicate assets', 'view assets assets']);
        $this->build();

        $this->mergeFiles('a.jpg', 'b.jpg', $user)->assertForbidden();

        // Deleting unused assets is a permission of its own, which says nothing about files that are used.
        Role::find('limited')->permissions(['access cp', 'view asset usage', 'delete unused assets', 'view assets assets', 'delete assets assets'])->save();
        $this->mergeFiles('a.jpg', 'b.jpg', $user)->assertForbidden();

        Storage::disk('assets')->assertExists('b.jpg');

        Role::find('limited')->permissions(['access cp', 'view asset usage', 'delete duplicate assets', 'view assets assets', 'delete assets assets'])->save();
        $this->mergeFiles('a.jpg', 'b.jpg', $user)->assertOk()->assertJson(['removed' => true]);
    }

    #[Test]
    public function a_merge_waits_for_another_deletion_and_changes_nothing_when_that_takes_too_long()
    {
        $this->file('a.jpg');
        $this->file('b.jpg');
        $entry = $this->makeEntry('home', ['hero' => 'b.jpg']);
        $this->build();
        Defaults::$fileLockWait = 0;

        FileLock::during(fn () => $this->mergeFiles('a.jpg', 'b.jpg')
            ->assertStatus(409)
            ->assertJson(['message' => __('asset-usage::messages.errors.busy')]));

        $this->assertSame('b.jpg', Entry::find($entry->id())->get('hero'));
        $this->mergeFiles('a.jpg', 'b.jpg')->assertOk()->assertJson(['removed' => true]);
    }

    /** Two people who each keep the other file: the second gets its turn once the first is done. */
    #[Test]
    public function the_file_that_was_kept_is_not_merged_into_one_that_is_gone()
    {
        $a = $this->file('a.jpg');
        $b = $this->file('b.jpg');
        $entry = $this->makeEntry('home', ['hero' => 'b.jpg']);
        $this->build();
        $merger = new Merger;

        $this->assertNull($merger->merge($a, $b));

        try {
            $merger->merge($b, $a);
            $this->fail('It was merged.');
        } catch (MergeFailed $e) {
            $this->assertSame(__('asset-usage::messages.errors.asset_missing'), $e->getMessage());
        }

        Storage::disk('assets')->assertExists('a.jpg');
        $this->assertSame('a.jpg', Entry::find($entry->id())->get('hero'));
    }

    #[Test]
    public function the_list_leaves_out_containers_the_user_cannot_view()
    {
        $this->file('a.jpg');
        $this->file('b.jpg');
        $user = $this->userWith(['view asset usage']);
        $this->build();
        $this->assertCount(1, $this->found()['data']);

        $this->actingAs($user)->getJson(cp_route('asset-usage.duplicates.list'))->assertOk()->assertJson(['data' => []]);
        $this->actingAs($this->userWith([]))->getJson(cp_route('asset-usage.duplicates.list'))->assertForbidden();
    }
}
