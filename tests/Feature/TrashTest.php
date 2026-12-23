<?php

namespace KeyAgency\AssetUsage\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use KeyAgency\AssetUsage\Compression\Analyzer;
use KeyAgency\AssetUsage\Compression\Backups;
use KeyAgency\AssetUsage\Log\AssetLog;
use KeyAgency\AssetUsage\Log\Source;
use KeyAgency\AssetUsage\Support\Defaults;
use KeyAgency\AssetUsage\Support\FileLock;
use KeyAgency\AssetUsage\Tests\Support\Images;
use KeyAgency\AssetUsage\Tests\TestCase;
use KeyAgency\AssetUsage\Trash\Trash;
use KeyAgency\AssetUsage\Trash\TrashFailed;
use KeyAgency\AssetUsage\Usage\IndexBuilder;
use KeyAgency\AssetUsage\Usage\IndexStore;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Events\AssetDeleted;
use Statamic\Events\AssetDeleting;
use Statamic\Facades\Asset;
use Statamic\Facades\Role;
use Statamic\Facades\User;

class TrashTest extends TestCase
{
    private const ID = 'assets::img/photo.jpg';

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeContainer('assets', ['img/photo.jpg', 'img/other.jpg']);
    }

    private function photo(array $data = [])
    {
        return $this->makeAsset('assets', 'img/photo.jpg', $data);
    }

    private function build(): void
    {
        (new IndexBuilder(new IndexStore))->build();
    }

    private function remove(array $ids = [self::ID])
    {
        return $this->actingAs($this->superUser())->deleteJson(cp_route('asset-usage.destroy'), ['ids' => $ids]);
    }

    private function restore(?string $entry = null)
    {
        return $this->postJson(cp_route('asset-usage.log.restore'), ['id' => $entry ?? $this->entry()['id']]);
    }

    private function entry(): array
    {
        return (new AssetLog)->entries(AssetLog::DELETED)[0];
    }

    #[Test]
    public function a_file_deleted_from_the_tools_page_can_be_restored_with_its_data()
    {
        // A real image, because Statamic opens it once it has a focal point.
        Storage::disk('assets')->put('img/photo.jpg', $contents = Images::jpeg(40, 30));
        $this->photo(['alt' => 'A photo', 'focus' => '20-30-1']);
        $this->superUser();
        $this->build();

        $this->remove()->assertOk()->assertJson(['deleted' => 1, 'errors' => [], 'remaining' => []]);

        Storage::disk('assets')->assertMissing('img/photo.jpg');
        $this->assertNull(Asset::find(self::ID));

        $this->restore()->assertOk();

        $this->assertSame($contents, Storage::disk('assets')->get('img/photo.jpg'));
        $asset = Asset::find(self::ID);
        $this->assertSame('A photo', $asset->get('alt'));
        $this->assertSame('20-30-1', $asset->get('focus'));

        // Also after a cache clear, so from the file rather than from memory.
        $this->assertStringContainsString('A photo', Storage::disk('assets')->get('img/.meta/photo.jpg.yaml'));

        $this->assertNotNull($this->entry()['restored_at']);
        $this->assertSame(0, (new AssetLog)->deletionTotals()['count']);
        $this->assertSame(['files' => 0, 'bytes' => 0], (new Trash)->totals());
    }

    #[Test]
    public function the_command_uses_the_trash_too()
    {
        $this->build();

        $this->artisan('statamic:asset-usage:unused --delete --force')->assertExitCode(0);

        $this->assertSame(2, (new Trash)->totals()['files']);
        $this->assertTrue((new Trash)->has($this->entry()['trash']));
    }

    /** A merge that gets in between can move references to a file further down the list. */
    #[Test]
    public function the_command_checks_the_content_again_after_giving_others_a_turn()
    {
        Storage::disk('assets')->put('img/third.jpg', 'fake-file-contents');
        Defaults::$deleteSeconds = 0;
        $this->build();
        $paths = ['img/photo.jpg', 'img/other.jpg', 'img/third.jpg'];
        $used = null;

        Event::listen(AssetDeleted::class, function (AssetDeleted $event) use ($paths, &$used) {
            if ($used === null) {
                $used = array_values(array_diff($paths, [$event->asset->path()]))[0];
                $this->makeEntry('home', ['image' => $used]);
            }
        });

        $this->artisan('statamic:asset-usage:unused --delete --force')
            ->expectsOutputToContain('2 assets deleted.')
            ->assertExitCode(0);

        $this->assertSame([$used], Storage::disk('assets')->files('img'));
    }

    /** Statamic's asset browser deletes for good, as it always has. */
    #[Test]
    public function a_file_deleted_elsewhere_does_not_go_through_the_trash()
    {
        $this->photo()->delete();

        $this->assertNull($this->entry()['trash']);
        $this->assertSame(0, (new Trash)->totals()['files']);
    }

    #[Test]
    public function without_a_trash_a_file_is_deleted_for_good()
    {
        config(['statamic.asset-usage.trash_days' => 0]);
        $this->superUser();
        $this->build();

        $this->remove()->assertJson(['deleted' => 1]);

        $this->assertNull($this->entry()['trash']);
        $this->assertSame(0, (new Trash)->totals()['files']);
        $this->restore()->assertStatus(409);
    }

    #[Test]
    public function a_file_that_cannot_be_kept_is_not_deleted()
    {
        $this->superUser();
        $this->build();

        // A file where the directory should be, so nothing can be written there.
        File::put((new Trash)->directory(), '');

        $this->remove()->assertJson([
            'deleted' => 0,
            'errors' => [self::ID => __('asset-usage::messages.errors.trash_failed')],
        ]);

        Storage::disk('assets')->assertExists('img/photo.jpg');
        $this->assertSame([], (new AssetLog)->entries());
    }

    #[Test]
    public function a_cancelled_deletion_is_reported_and_leaves_nothing_in_the_trash()
    {
        $this->superUser();
        $this->build();
        Event::listen(AssetDeleting::class, fn () => false);

        $this->remove()->assertJson([
            'deleted' => 0,
            'errors' => [self::ID => __('asset-usage::messages.errors.delete_cancelled')],
        ]);

        Storage::disk('assets')->assertExists('img/photo.jpg');
        $this->assertSame(0, (new Trash)->totals()['files']);
    }

    #[Test]
    public function restoring_never_overwrites_another_file()
    {
        $this->superUser();
        $this->build();
        $this->remove();

        Storage::disk('assets')->put('img/photo.jpg', 'a new file');

        $this->restore()->assertStatus(409)->assertJson(['message' => __('asset-usage::messages.errors.trash_path_taken')]);

        $this->assertSame('a new file', Storage::disk('assets')->get('img/photo.jpg'));
        $this->assertTrue((new Trash)->has($this->entry()['trash']));
        $this->assertNull($this->entry()['restored_at']);
    }

    #[Test]
    public function a_file_whose_container_is_no_longer_enabled_stays_in_the_trash()
    {
        (new Trash)->delete($this->photo(), Source::TOOLS);
        config(['statamic.asset-usage.containers' => ['documents']]);

        try {
            (new Trash)->restore($this->entry()['trash']);
            $this->fail('It was restored.');
        } catch (TrashFailed $e) {
            $this->assertSame('trash_container_missing', $e->reason);
        }

        $this->assertSame(1, (new Trash)->totals()['files']);
    }

    #[Test]
    public function an_id_that_is_not_one_of_the_trash_is_never_read()
    {
        File::ensureDirectoryExists(storage_path('statamic/asset-usage/elsewhere'));
        File::put(storage_path('statamic/asset-usage/elsewhere/meta.json'), json_encode(['container' => 'assets', 'path' => 'x.jpg']));

        $this->assertFalse((new Trash)->has('../elsewhere'));
        $this->assertFalse((new Trash)->has(null));
    }

    #[Test]
    public function restoring_needs_the_delete_permission_and_upload_rights()
    {
        $this->superUser();
        $this->build();
        $this->remove();

        $permissions = ['access cp', 'view asset usage', 'view asset log', 'view assets assets'];

        foreach ([[], ['delete unused assets'], ['upload assets assets']] as $i => $extra) {
            Role::make("role{$i}")->addPermission([...$permissions, ...$extra])->save();
            $user = tap(User::make()->email("user{$i}@example.com")->assignRole("role{$i}"))->save();

            $this->actingAs($user);
            $this->restore()->assertForbidden();
        }

        Role::make('all')->addPermission([...$permissions, 'delete unused assets', 'upload assets assets'])->save();
        $this->actingAs(tap(User::make()->email('all@example.com')->assignRole('all'))->save());
        $this->restore()->assertOk();
    }

    #[Test]
    public function who_may_delete_duplicates_may_restore_as_well()
    {
        $this->superUser();
        $this->build();
        $this->remove();

        Role::make('duplicates')->addPermission(['access cp', 'view asset usage', 'view asset log', 'view assets assets', 'delete duplicate assets', 'upload assets assets'])->save();
        $this->actingAs(tap(User::make()->email('duplicates@example.com')->assignRole('duplicates'))->save());

        $this->restore()->assertOk();
    }

    #[Test]
    public function the_tools_page_and_the_command_delete_nothing_during_another_deletion()
    {
        $this->superUser();
        $this->build();
        Defaults::$fileLockWait = 0;

        FileLock::during(function () {
            $this->remove()->assertStatus(409)->assertJson(['message' => __('asset-usage::messages.errors.busy')]);
            $this->artisan('statamic:asset-usage:unused --delete --force')
                ->expectsOutputToContain('0 assets deleted.')
                ->assertExitCode(0);
        });

        Storage::disk('assets')->assertExists('img/photo.jpg');
        $this->remove()->assertOk()->assertJson(['deleted' => 1]);
    }

    #[Test]
    public function a_restore_during_another_one_leaves_the_file_in_the_trash()
    {
        $this->superUser();
        $this->build();
        $this->remove();
        Defaults::$fileLockWait = 0;

        FileLock::during(fn () => $this->restore()
            ->assertStatus(409)
            ->assertJson(['message' => __('asset-usage::messages.errors.busy')]));

        $this->restore()->assertOk();
    }

    #[Test]
    public function an_entry_the_user_cannot_see_cannot_be_restored()
    {
        $this->superUser();
        $this->build();
        $this->remove();

        Role::make('log')->addPermission(['access cp', 'view asset usage', 'view asset log', 'delete unused assets'])->save();
        $this->actingAs(tap(User::make()->email('log@example.com')->assignRole('log'))->save());

        $this->restore()->assertNotFound();
        $this->restore('nope')->assertNotFound();
    }

    #[Test]
    public function the_log_page_says_what_can_be_restored()
    {
        $this->superUser();
        $this->build();
        $this->remove();

        $row = fn () => $this->get(cp_route('asset-usage.log'))->assertOk()->viewData('page')['props']['entries'][0];

        $this->assertTrue($row()['restorable']);
        $this->assertNotNull($row()['kept_until']);

        $this->restore()->assertOk();

        $this->assertFalse($row()['restorable']);
        $this->assertNull($row()['kept_until']);
        $this->assertNotNull($row()['edit_url']);
    }

    #[Test]
    public function files_leave_the_trash_after_the_set_number_of_days()
    {
        (new Trash)->delete($this->photo(), Source::TOOLS);

        $this->travel(29)->days();
        $this->assertSame(0, (new Trash)->prune());

        $this->travel(2)->days();
        $this->artisan('statamic:asset-usage:prune-trash')->assertExitCode(0);
        $this->assertSame(0, (new Trash)->totals()['files']);
    }

    #[Test]
    public function files_are_kept_forever_when_trash_days_is_null()
    {
        config(['statamic.asset-usage.trash_days' => null]);
        (new Trash)->delete($this->photo(), Source::TOOLS);

        $this->travel(5)->years();

        $this->assertSame(0, (new Trash)->prune());
        $this->assertNull((new Trash)->expiresAt($this->entry()['trash']));
    }

    #[Test]
    public function the_trash_can_be_emptied_by_hand()
    {
        (new Trash)->delete($this->photo(), Source::TOOLS);

        $this->artisan('statamic:asset-usage:prune-trash --all')
            ->expectsConfirmation('Permanently delete all 1 files in the trash (18 B)?', 'no')
            ->assertExitCode(0);
        $this->assertSame(1, (new Trash)->totals()['files']);

        $this->artisan('statamic:asset-usage:prune-trash --all --force')->assertExitCode(0);
        $this->assertSame(0, (new Trash)->totals()['files']);
    }

    #[Test]
    public function a_restored_image_that_was_compressed_is_not_offered_again()
    {
        $asset = $this->photo();
        (new Backups)->store($asset);
        (new Backups)->markCompressed($asset, Analyzer::version($asset));

        (new Trash)->delete($asset, Source::TOOLS);
        $restored = (new Trash)->restore($this->entry()['trash']);

        $this->assertTrue((new Backups)->producedCurrentFile($restored, Analyzer::version($restored)));
    }

    /** A deploy or an import changes content without an event, so the index is wrong until the next refresh. */
    #[Test]
    public function content_is_read_again_before_anything_is_deleted()
    {
        $entry = $this->makeEntry('home', ['title' => 'Home']);
        $this->superUser();
        $this->build();
        $entry->set('hero', 'img/photo.jpg')->saveQuietly();

        $this->assertFalse((new IndexStore)->indexOrEmpty()->isUsed(self::ID));

        $response = $this->remove([self::ID, 'assets::img/other.jpg'])->assertJson(['deleted' => 1]);

        $this->assertSame([self::ID], array_keys($response->json('errors')));
        Storage::disk('assets')->assertExists('img/photo.jpg');
        $this->assertTrue((new IndexStore)->indexOrEmpty()->isUsed(self::ID));
    }

    #[Test]
    public function the_command_reads_content_again_before_deleting()
    {
        $entry = $this->makeEntry('home', ['title' => 'Home']);
        $this->build();
        $entry->set('hero', 'img/photo.jpg')->saveQuietly();

        $this->artisan('statamic:asset-usage:unused --delete --force')->assertExitCode(0);

        Storage::disk('assets')->assertExists('img/photo.jpg');
        Storage::disk('assets')->assertMissing('img/other.jpg');
    }
}
