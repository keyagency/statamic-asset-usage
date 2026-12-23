<?php

namespace KeyAgency\AssetUsage\Tests\Feature;

use Closure;
use KeyAgency\AssetUsage\Tests\TestCase;
use KeyAgency\AssetUsage\Usage\IndexBuilder;
use KeyAgency\AssetUsage\Usage\IndexStore;
use KeyAgency\AssetUsage\Usage\ItemUsageUpdater;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Addon;
use Statamic\Facades\Asset;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Fieldset;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Nav;
use Statamic\Facades\Site;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\User;
use Statamic\Facades\UserGroup;

class IncrementalUpdateTest extends TestCase
{
    private function build(): void
    {
        (new IndexBuilder(new IndexStore))->build();
    }

    private function index()
    {
        return (new IndexStore)->indexOrEmpty();
    }

    #[Test]
    public function saving_an_entry_records_a_newly_placed_asset()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->makeEntry('home', ['title' => 'Home']);
        $this->build();

        $this->assertFalse($this->index()->isUsed('assets::img/photo.jpg'));

        $entry->set('hero', 'img/photo.jpg')->save();

        $this->assertTrue($this->index()->isUsed('assets::img/photo.jpg'));
        $this->assertSame('hero', $this->index()->for('assets::img/photo.jpg')[0]->field);
    }

    #[Test]
    public function the_index_is_read_once_per_request_and_again_after_a_change()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->makeEntry('home', ['title' => 'Home']);
        $this->build();

        $first = (new IndexStore)->index();

        $this->assertSame($first, (new IndexStore)->index());

        $entry->set('hero', 'img/photo.jpg')->save();

        $this->assertNotSame($first, (new IndexStore)->index());
        $this->assertTrue($this->index()->isUsed('assets::img/photo.jpg'));

        (new IndexStore)->delete();

        $this->assertNull((new IndexStore)->index());
    }

    #[Test]
    public function the_first_save_on_a_fresh_install_builds_the_index()
    {
        $this->makeContainer('assets', ['img/photo.jpg', 'img/other.jpg']);

        $this->assertFalse((new IndexStore)->exists());

        $this->makeEntry('home', ['title' => 'Home', 'hero' => 'img/photo.jpg']);

        $store = new IndexStore;

        $this->assertTrue($store->exists());
        $this->assertFalse($store->isStale());
        $this->assertTrue($this->index()->isUsed('assets::img/photo.jpg'));
        $this->assertFalse($this->index()->isUsed('assets::img/other.jpg'));
    }

    #[Test]
    public function the_first_save_leaves_the_index_alone_when_auto_update_is_off()
    {
        config(['statamic.asset-usage.auto_update' => false]);

        $this->makeContainer('assets', ['img/photo.jpg']);
        $this->makeEntry('home', ['title' => 'Home', 'hero' => 'img/photo.jpg']);

        $this->assertFalse((new IndexStore)->exists());
    }

    #[Test]
    public function saving_an_entry_drops_an_asset_that_was_removed()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->makeEntry('home', ['title' => 'Home', 'hero' => 'img/photo.jpg']);
        $this->build();

        $this->assertTrue($this->index()->isUsed('assets::img/photo.jpg'));

        $entry->remove('hero')->save();

        $this->assertFalse($this->index()->isUsed('assets::img/photo.jpg'));
    }

    #[Test]
    public function it_does_not_leave_a_stale_row_when_a_reference_moves_to_another_field()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->makeEntry('home', ['title' => 'Home', 'hero' => 'img/photo.jpg']);
        $this->build();

        $entry->remove('hero')->set('og_image', 'img/photo.jpg')->save();

        $usages = $this->index()->for('assets::img/photo.jpg');

        $this->assertCount(1, $usages);
        $this->assertSame('og_image', $usages[0]->field);
    }

    #[Test]
    public function deleting_an_entry_drops_its_usages()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->makeEntry('home', ['title' => 'Home', 'hero' => 'img/photo.jpg']);
        $this->build();

        $entry->delete();

        $this->assertFalse($this->index()->isUsed('assets::img/photo.jpg'));
    }

    /**
     * Statamic saves the entry before it deletes the working copy, so the
     * EntrySaved handler still sees the draft. Only the revision's deletion
     * tells us it's gone.
     */
    #[Test]
    public function publishing_a_draft_drops_the_draft_usage()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->draftEntry(['hero' => 'img/photo.jpg']);
        $this->build();

        $this->assertSame(['entry_draft'], $this->typesFor('assets::img/photo.jpg'));

        $entry->fresh()->publishWorkingCopy();

        $this->assertSame(['entry'], $this->typesFor('assets::img/photo.jpg'));
    }

    #[Test]
    public function discarding_a_draft_drops_the_draft_usage()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->draftEntry(['hero' => 'img/photo.jpg']);
        $this->build();

        $this->assertSame(['entry_draft'], $this->typesFor('assets::img/photo.jpg'));

        $entry->fresh()->deleteWorkingCopy();

        $this->assertFalse($this->index()->isUsed('assets::img/photo.jpg'));
    }

    #[Test]
    public function deleting_an_ordinary_revision_leaves_the_draft_usage_alone()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->draftEntry(['hero' => 'img/photo.jpg']);
        $this->build();

        tap($entry->fresh()->makeRevision()->message('a snapshot'))->save()->delete();

        $this->assertSame(['entry_draft'], $this->typesFor('assets::img/photo.jpg'));
    }

    /** The CP saves a draft of a published entry as a revision, without saving the entry. */
    #[Test]
    public function saving_a_draft_of_a_published_entry_records_a_newly_placed_asset()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->publishedEntry();
        $this->build();

        $this->saveDraft($entry, ['hero' => 'img/photo.jpg']);

        $this->assertSame(['entry_draft'], $this->typesFor('assets::img/photo.jpg'));
    }

    #[Test]
    public function saving_a_draft_drops_an_asset_that_was_removed_from_it()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->publishedEntry();
        $this->build();

        $this->saveDraft($entry, ['hero' => 'img/photo.jpg']);
        $this->saveDraft($entry, []);

        $this->assertFalse($this->index()->isUsed('assets::img/photo.jpg'));
    }

    #[Test]
    public function saving_an_ordinary_revision_records_nothing()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->publishedEntry();
        $this->build();

        $entry->fresh()->set('hero', 'img/photo.jpg')->makeRevision()->message('a snapshot')->save();

        $this->assertFalse($this->index()->isUsed('assets::img/photo.jpg'));
    }

    #[Test]
    public function saving_a_draft_records_nothing_when_drafts_do_not_count()
    {
        config(['statamic.asset-usage.include_working_copies' => false]);

        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->publishedEntry();
        $this->build();

        $this->saveDraft($entry, ['hero' => 'img/photo.jpg']);

        $this->assertFalse($this->index()->isUsed('assets::img/photo.jpg'));
    }

    private function publishedEntry()
    {
        config(['statamic.revisions.enabled' => true]);

        $entry = $this->makeEntry('home', ['title' => 'Home']);

        Collection::findByHandle('pages')->revisionsEnabled(true)->save();

        return $entry->fresh();
    }

    /** What EntriesController::update() does for a published entry with revisions. */
    private function saveDraft($entry, array $data): void
    {
        $entry->fresh()->data(['title' => 'Home'] + $data)->makeWorkingCopy()->save();
    }

    /** An unpublished entry whose working copy holds the given data. */
    private function draftEntry(array $draftData)
    {
        config(['statamic.revisions.enabled' => true]);

        $entry = $this->makeEntry('home', ['title' => 'Home']);

        Collection::findByHandle('pages')->revisionsEnabled(true)->save();

        $entry = $entry->fresh();
        $entry->published(false)->save();

        $working = $entry->makeWorkingCopy();
        $working->attribute('data', array_merge($working->attribute('data'), $draftData));
        $working->save();

        return $entry;
    }

    /** @return string[] */
    private function typesFor(string $assetId): array
    {
        return collect($this->index()->for($assetId))->map(fn ($usage) => $usage->type)->all();
    }

    #[Test]
    public function one_entry_losing_a_reference_leaves_another_entrys_usage_alone()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $first = $this->makeEntry('home', ['title' => 'Home', 'hero' => 'img/photo.jpg']);
        $this->makeEntry('about', ['title' => 'About', 'hero' => 'img/photo.jpg']);
        $this->build();

        $this->assertSame(2, $this->index()->countFor('assets::img/photo.jpg'));

        $first->remove('hero')->save();

        $usages = $this->index()->for('assets::img/photo.jpg');

        $this->assertCount(1, $usages);
        $this->assertSame('About', $usages[0]->title);
    }

    #[Test]
    public function saving_a_global_set_updates_the_index()
    {
        $this->makeContainer('assets', ['img/logo.svg']);
        $set = tap(GlobalSet::make('branding')->title('Branding'))->save();
        $variables = tap($set->makeLocalization(Site::default()->handle()))->save();
        $this->build();

        $variables->set('logo', 'img/logo.svg')->save();

        $this->assertSame('global', $this->index()->for('assets::img/logo.svg')[0]->type);
    }

    #[Test]
    public function saving_a_nav_updates_the_index()
    {
        $this->makeContainer('assets', ['docs/brochure.pdf']);
        $nav = tap(Nav::make()->handle('main')->title('Main'))->save();
        $nav->makeTree(Site::default()->handle(), [])->save();
        $this->build();

        $nav->in(Site::default()->handle())->tree([
            ['id' => 'node-1', 'title' => 'Brochure', 'url' => 'asset::assets::docs/brochure.pdf'],
        ])->save();

        $this->assertSame('nav', $this->index()->for('assets::docs/brochure.pdf')[0]->type);
    }

    #[Test]
    public function saving_a_user_updates_the_index()
    {
        $this->makeContainer('assets', ['img/avatar.jpg']);
        $user = tap(User::make()->email('robin@example.com'))->save();
        $this->build();

        $user->set('avatar', 'img/avatar.jpg')->save();

        $this->assertSame('user', $this->index()->for('assets::img/avatar.jpg')[0]->type);
    }

    #[Test]
    public function deleting_an_asset_drops_the_usages_pointing_at_it()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $this->makeEntry('home', ['title' => 'Home', 'hero' => 'img/photo.jpg']);
        $this->makeAsset('assets', 'img/photo.jpg');
        $this->build();

        $this->assertTrue($this->index()->isUsed('assets::img/photo.jpg'));

        Asset::find('assets::img/photo.jpg')->delete();

        $this->assertFalse($this->index()->isUsed('assets::img/photo.jpg'));
    }

    /**
     * Statamic's Replace action can leave the original in place, and it doesn't
     * rewrite navs, so the original can still be in use afterwards.
     */
    #[Test]
    public function replacing_an_asset_keeps_the_usages_of_an_original_that_stays()
    {
        $this->makeContainer('assets', ['docs/old.pdf', 'docs/new.pdf']);
        $original = $this->makeAsset('assets', 'docs/old.pdf');
        $replacement = $this->makeAsset('assets', 'docs/new.pdf');

        $nav = tap(Nav::make()->handle('main')->title('Main'))->save();
        $nav->makeTree(Site::default()->handle(), [
            ['id' => 'node-1', 'title' => 'Brochure', 'url' => 'asset::assets::docs/old.pdf'],
        ])->save();
        $this->build();

        $replacement->replace($original, false);

        $this->assertSame(['nav'], $this->typesFor('assets::docs/old.pdf'));
    }

    #[Test]
    public function replacing_an_asset_drops_the_usages_of_an_original_that_is_deleted()
    {
        $this->makeContainer('assets', ['docs/old.pdf', 'docs/new.pdf']);
        $original = $this->makeAsset('assets', 'docs/old.pdf');
        $replacement = $this->makeAsset('assets', 'docs/new.pdf');

        $nav = tap(Nav::make()->handle('main')->title('Main'))->save();
        $nav->makeTree(Site::default()->handle(), [
            ['id' => 'node-1', 'title' => 'Brochure', 'url' => 'asset::assets::docs/old.pdf'],
        ])->save();
        $this->build();

        $replacement->replace($original, true);

        $this->assertFalse($this->index()->isUsed('assets::docs/old.pdf'));
    }

    #[Test]
    public function it_stays_out_of_the_way_when_auto_update_is_off()
    {
        config(['statamic.asset-usage.auto_update' => false]);

        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->makeEntry('home', ['title' => 'Home']);
        $this->build();

        $entry->set('hero', 'img/photo.jpg')->save();

        $this->assertFalse($this->index()->isUsed('assets::img/photo.jpg'));
    }

    #[Test]
    public function an_entry_created_after_the_build_is_picked_up()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $this->build();

        Entry::make()
            ->collection(tap(Collection::make('pages')->title('Pages'))->save())
            ->slug('new')
            ->data(['title' => 'New', 'hero' => 'img/photo.jpg'])
            ->save();

        $this->assertTrue($this->index()->isUsed('assets::img/photo.jpg'));
    }

    #[Test]
    public function saving_a_collection_records_an_asset_added_to_its_cascade()
    {
        $this->makeContainer('assets', ['img/fallback.jpg']);
        $this->makeEntry('home', ['title' => 'Home']);
        $this->build();

        $this->assertFalse($this->index()->isUsed('assets::img/fallback.jpg'));

        Collection::findByHandle('pages')->cascade(['seo' => ['image' => 'img/fallback.jpg']])->save();

        $this->assertTrue($this->index()->isUsed('assets::img/fallback.jpg'));
    }

    #[Test]
    public function saving_a_collection_drops_an_asset_removed_from_its_cascade()
    {
        $this->makeContainer('assets', ['img/fallback.jpg']);
        $this->makeEntry('home', ['title' => 'Home']);
        Collection::findByHandle('pages')->cascade(['seo' => ['image' => 'img/fallback.jpg']])->save();
        $this->build();

        $this->assertTrue($this->index()->isUsed('assets::img/fallback.jpg'));

        Collection::findByHandle('pages')->cascade([])->save();

        $this->assertFalse($this->index()->isUsed('assets::img/fallback.jpg'));
    }

    #[Test]
    public function deleting_a_collection_drops_the_assets_from_its_cascade()
    {
        $this->makeContainer('assets', ['img/fallback.jpg']);
        $this->makeEntry('home', ['title' => 'Home']);
        Collection::findByHandle('pages')->cascade(['seo' => ['image' => 'img/fallback.jpg']])->save();
        $this->build();

        Collection::findByHandle('pages')->delete();

        $this->assertFalse($this->index()->isUsed('assets::img/fallback.jpg'));
    }

    #[Test]
    public function saving_a_taxonomy_records_an_asset_added_to_its_cascade()
    {
        $this->makeContainer('assets', ['img/topic.jpg']);
        Taxonomy::make('topics')->title('Topics')->save();
        $this->build();

        $this->assertFalse($this->index()->isUsed('assets::img/topic.jpg'));

        Taxonomy::findByHandle('topics')->cascade(['seo' => ['image' => 'img/topic.jpg']])->save();

        $this->assertTrue($this->index()->isUsed('assets::img/topic.jpg'));
    }

    #[Test]
    public function deleting_a_taxonomy_drops_the_assets_from_its_cascade()
    {
        $this->makeContainer('assets', ['img/topic.jpg']);
        Taxonomy::make('topics')->title('Topics')->cascade(['seo' => ['image' => 'img/topic.jpg']])->save();
        $this->build();

        $this->assertTrue($this->index()->isUsed('assets::img/topic.jpg'));

        Taxonomy::findByHandle('topics')->delete();

        $this->assertFalse($this->index()->isUsed('assets::img/topic.jpg'));
    }

    #[Test]
    public function saving_addon_settings_records_a_newly_placed_asset()
    {
        $this->makeContainer('assets', ['img/social.jpg']);
        $this->fakeAddon('acme/seo-thing');
        $this->build();

        $this->assertFalse($this->index()->isUsed('assets::img/social.jpg'));

        Addon::get('acme/seo-thing')->settings()->set('site_defaults', ['image' => 'img/social.jpg'])->save();

        $this->assertTrue($this->index()->isUsed('assets::img/social.jpg'));
    }

    #[Test]
    public function saving_a_blueprint_records_an_asset_added_as_a_default()
    {
        $this->makeContainer('assets', ['img/placeholder.jpg']);
        $this->makeEntry('home', ['title' => 'Home']);
        $this->build();

        $this->assertFalse($this->index()->isUsed('assets::img/placeholder.jpg'));

        $this->makeBlueprint('collections/pages', 'pages', ['hero' => 'img/placeholder.jpg']);

        $this->assertTrue($this->index()->isUsed('assets::img/placeholder.jpg'));
    }

    #[Test]
    public function deleting_a_blueprint_drops_the_assets_it_defaulted_to()
    {
        $this->makeContainer('assets', ['img/placeholder.jpg']);
        $this->makeBlueprint('collections/pages', 'pages', ['hero' => 'img/placeholder.jpg']);
        $this->makeEntry('home', ['title' => 'Home']);
        $this->build();

        $this->assertTrue($this->index()->isUsed('assets::img/placeholder.jpg'));

        Blueprint::find('collections/pages.pages')->delete();

        $this->assertFalse($this->index()->isUsed('assets::img/placeholder.jpg'));
    }

    #[Test]
    public function saving_a_fieldset_records_an_asset_added_as_a_default()
    {
        $this->makeContainer('assets', ['img/shared.jpg']);
        $this->build();

        $this->assertFalse($this->index()->isUsed('assets::img/shared.jpg'));

        Fieldset::make('seo')->setContents(['title' => 'Seo', 'fields' => [[
            'handle' => 'share_image',
            'field' => ['type' => 'assets', 'container' => 'assets', 'max_files' => 1, 'default' => 'img/shared.jpg'],
        ]]])->save();

        $this->assertTrue($this->index()->isUsed('assets::img/shared.jpg'));
    }

    #[Test]
    public function deleting_a_fieldset_drops_the_assets_it_defaulted_to()
    {
        $this->makeContainer('assets', ['img/shared.jpg']);

        Fieldset::make('seo')->setContents(['title' => 'Seo', 'fields' => [[
            'handle' => 'share_image',
            'field' => ['type' => 'assets', 'container' => 'assets', 'max_files' => 1, 'default' => 'img/shared.jpg'],
        ]]])->save();

        $this->build();

        $this->assertTrue($this->index()->isUsed('assets::img/shared.jpg'));

        Fieldset::find('seo')->delete();

        $this->assertFalse($this->index()->isUsed('assets::img/shared.jpg'));
    }

    /**
     * Deleting a collection leaves its blueprints on disk and fires no
     * BlueprintDeleted, so nothing else would ever drop their defaults.
     */
    #[Test]
    public function deleting_a_collection_drops_the_defaults_from_its_blueprints()
    {
        $this->makeContainer('assets', ['img/placeholder.jpg']);
        $this->makeBlueprint('collections/pages', 'pages', ['hero' => 'img/placeholder.jpg']);
        $this->makeEntry('home', ['title' => 'Home']);
        $this->build();

        $this->assertTrue($this->index()->isUsed('assets::img/placeholder.jpg'));

        Collection::findByHandle('pages')->delete();

        $this->assertFalse($this->index()->isUsed('assets::img/placeholder.jpg'));
    }

    #[Test]
    public function deleting_a_taxonomy_drops_the_defaults_from_its_blueprints()
    {
        $this->makeContainer('assets', ['img/term-default.jpg']);
        Taxonomy::make('topics')->title('Topics')->save();
        $this->makeBlueprint('taxonomies/topics', 'topics', ['icon' => 'img/term-default.jpg']);
        $this->build();

        $this->assertTrue($this->index()->isUsed('assets::img/term-default.jpg'));

        Taxonomy::findByHandle('topics')->delete();

        $this->assertFalse($this->index()->isUsed('assets::img/term-default.jpg'));
    }

    /**
     * A namespace ends on a whole handle, so deleting `pages` has to leave
     * `pages-archive` where it is.
     */
    #[Test]
    public function deleting_a_collection_leaves_a_similarly_named_ones_blueprints_alone()
    {
        $this->makeContainer('assets', ['img/placeholder.jpg', 'img/archived.jpg']);

        $this->makeBlueprint('collections/pages', 'pages', ['hero' => 'img/placeholder.jpg']);
        $this->makeEntry('home', ['title' => 'Home']);

        $this->makeBlueprint('collections/pages-archive', 'pages-archive', ['hero' => 'img/archived.jpg']);
        $this->makeEntry('old', ['title' => 'Old'], 'pages-archive');

        $this->build();

        Collection::findByHandle('pages')->delete();

        $this->assertFalse($this->index()->isUsed('assets::img/placeholder.jpg'));
        $this->assertTrue($this->index()->isUsed('assets::img/archived.jpg'));
    }

    /** Runs a build and calls back once, after the first entry has been read. */
    private function buildWhile(Closure $change): void
    {
        $done = false;

        (new IndexBuilder(new IndexStore))->build(function ($item) use (&$done, $change) {
            if (! $done && $item->type === 'entry') {
                $done = true;
                $change();
            }
        });

        $this->assertTrue($done);
    }

    #[Test]
    public function an_entry_saved_during_a_rebuild_is_kept()
    {
        $this->makeContainer('assets', ['img/old.jpg', 'img/new.jpg']);
        $entry = $this->makeEntry('home', ['title' => 'Home', 'hero' => 'img/old.jpg']);
        $this->build();

        $this->buildWhile(fn () => Entry::find($entry->id())->set('hero', 'img/new.jpg')->save());

        $this->assertTrue($this->index()->isUsed('assets::img/new.jpg'));
        $this->assertFalse($this->index()->isUsed('assets::img/old.jpg'));
    }

    #[Test]
    public function an_entry_saved_during_the_first_build_is_kept()
    {
        $this->makeContainer('assets', ['img/new.jpg']);
        $entry = $this->makeEntry('home', ['title' => 'Home']);
        (new IndexStore)->delete();

        $this->buildWhile(fn () => Entry::find($entry->id())->set('hero', 'img/new.jpg')->save());

        $this->assertTrue($this->index()->isUsed('assets::img/new.jpg'));
    }

    #[Test]
    public function content_deleted_during_a_rebuild_does_not_come_back()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $entry = $this->makeEntry('home', ['title' => 'Home', 'hero' => 'img/photo.jpg']);
        $this->build();

        $this->buildWhile(fn () => Entry::find($entry->id())->delete());

        $this->assertFalse($this->index()->isUsed('assets::img/photo.jpg'));
    }

    #[Test]
    public function an_asset_deleted_during_a_rebuild_does_not_come_back()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $this->makeAsset('assets', 'img/photo.jpg');
        $this->makeEntry('home', ['title' => 'Home', 'hero' => 'img/photo.jpg']);
        $this->build();

        $this->buildWhile(fn () => (new ItemUsageUpdater(new IndexStore))->forgetAssets('assets::img/photo.jpg'));

        $this->assertFalse($this->index()->isUsed('assets::img/photo.jpg'));
    }

    #[Test]
    public function changes_made_during_a_rebuild_are_not_kept_once_it_is_done()
    {
        $this->makeContainer('assets', ['img/new.jpg']);
        $entry = $this->makeEntry('home', ['title' => 'Home']);
        $this->build();

        $this->buildWhile(fn () => Entry::find($entry->id())->set('hero', 'img/new.jpg')->save());

        $this->assertArrayNotHasKey('changes', (new IndexStore)->payload());
    }

    #[Test]
    public function saving_and_deleting_a_user_group_updates_the_index()
    {
        $this->makeContainer('assets', ['img/logo.jpg']);
        $this->build();

        $group = UserGroup::make()->handle('team')->data(['logo' => 'img/logo.jpg']);
        $group->save();
        $this->assertTrue($this->index()->isUsed('assets::img/logo.jpg'));

        $group->delete();
        $this->assertFalse($this->index()->isUsed('assets::img/logo.jpg'));
    }

    #[Test]
    public function renaming_a_user_group_leaves_nothing_behind_under_its_old_handle()
    {
        $this->makeContainer('assets', ['img/logo.jpg']);
        $this->build();

        $group = UserGroup::make()->handle('team')->data(['logo' => 'img/logo.jpg']);
        $group->save();
        $group->handle('crew')->save();

        $this->assertSame(['crew'], array_map(fn ($usage) => $usage->key, $this->index()->for('assets::img/logo.jpg')));
    }
}
