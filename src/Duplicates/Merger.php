<?php

namespace KeyAgency\AssetUsage\Duplicates;

use KeyAgency\AssetUsage\Log\Source;
use KeyAgency\AssetUsage\Support\AltText;
use KeyAgency\AssetUsage\Support\FileLock;
use KeyAgency\AssetUsage\Support\FilesBusy;
use KeyAgency\AssetUsage\Trash\Trash;
use KeyAgency\AssetUsage\Trash\TrashFailed;
use KeyAgency\AssetUsage\Usage\FreshUsages;
use KeyAgency\AssetUsage\Usage\IndexStore;
use KeyAgency\AssetUsage\Usage\Unused;
use KeyAgency\AssetUsage\Usage\Usage;
use Statamic\Assets\AssetReferenceUpdater;
use Statamic\Contracts\Assets\Asset;
use Statamic\Events\AssetReplaced;
use Statamic\Listeners\UpdateAssetReferences;

/**
 * Makes everything that refers to a copy refer to the file that stays, and
 * then deletes the copy.
 *
 * Statamic moves the references, with the code it runs when an asset is
 * replaced. That covers less than the index does: no navigations, form
 * submissions, templates or plain URLs, and no drafts before version 6.6.0. So
 * the content is read again afterwards, and a copy that is still used stays.
 */
final class Merger
{
    public function __construct(private readonly IndexStore $store = new IndexStore) {}

    /**
     * How many of these usages are in a place Statamic never changes. A plain
     * URL in an entry isn't among them: only trying shows that one.
     *
     * @param  Usage[]  $usages
     */
    public static function fixed(array $usages): int
    {
        $movable = ['entry', 'term', 'global', 'user'];

        // The part of Statamic that also changes working copies.
        if (method_exists(AssetReferenceUpdater::class, 'withoutSaving')) {
            $movable[] = 'entry_draft';
        }

        return count(array_filter($usages, fn (Usage $usage) => ! in_array($usage->type, $movable, true)));
    }

    /**
     * @return string|null why the copy is still there, or null when it is gone
     *
     * @throws MergeFailed before anything has changed
     */
    public function merge(Asset $keep, Asset $copy): ?string
    {
        try {
            return FileLock::during(fn () => $this->move($keep, $copy));
        } catch (FilesBusy $e) {
            throw new MergeFailed($e->translated(), previous: $e);
        }
    }

    private function move(Asset $keep, Asset $copy): ?string
    {
        $this->guard($keep, $copy);

        // Without these the copy's alt text would be gone with it.
        if (! $this->completeDetails($keep, $copy)) {
            throw new MergeFailed(__('asset-usage::messages.errors.save_cancelled'));
        }

        // Called rather than dispatched: the listener can be on a queue, or switched off in the site's config.
        app(UpdateAssetReferences::class)->handleReplaced(new AssetReplaced($copy, $keep));

        $usages = FreshUsages::refresh($this->store, [$keep->id(), $copy->id()]);

        if ($count = $usages->countFor($copy->id())) {
            return trans_choice('asset-usage::messages.duplicates.still_used', $count, ['count' => $count]);
        }

        try {
            return (new Trash)->delete($copy, Source::TOOLS) ? null : __('asset-usage::messages.errors.delete_cancelled');
        } catch (TrashFailed $e) {
            return $e->translated();
        }
    }

    private function guard(Asset $keep, Asset $copy): void
    {
        // Either can have been deleted while this one waited for its turn.
        if (! $keep->disk()->exists($keep->path()) || ! $copy->disk()->exists($copy->path())) {
            throw new MergeFailed(__('asset-usage::messages.errors.asset_missing'));
        }

        if ($reason = Unused::make($this->store)->protection($copy)) {
            throw new MergeFailed($reason);
        }

        $hash = FileHash::of($copy);

        // Read again: a file can have been replaced since the list was made.
        if ($hash === null || $hash !== FileHash::of($keep)) {
            throw new MergeFailed(__('asset-usage::messages.errors.not_identical'));
        }
    }

    /**
     * An alt text, focal point or other detail that only the copy has isn't
     * lost with it.
     *
     * @return bool false when a listener cancelled it
     */
    private function completeDetails(Asset $keep, Asset $copy): bool
    {
        $filled = fn ($value) => $value !== null && $value !== '' && $value !== [];
        $own = $keep->data()->filter($filled);
        $missing = $copy->data()->filter($filled)->diffKeys($own);

        // An image either has an alt text or is decorative.
        if ($own->has(AltText::FIELD) || $own->has(AltText::DECORATIVE)) {
            $missing = $missing->except([AltText::FIELD, AltText::DECORATIVE]);
        }

        return $missing->isEmpty() || $keep->merge($missing->all())->save() !== false;
    }
}
