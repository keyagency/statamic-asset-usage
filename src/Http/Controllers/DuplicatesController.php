<?php

namespace KeyAgency\AssetUsage\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use KeyAgency\AssetUsage\Duplicates\Duplicates;
use KeyAgency\AssetUsage\Duplicates\MergeFailed;
use KeyAgency\AssetUsage\Duplicates\Merger;
use KeyAgency\AssetUsage\Http\Controllers\Concerns\AuthorizesAssetUsage;
use KeyAgency\AssetUsage\Support\AltText;
use KeyAgency\AssetUsage\Support\NavIcon;
use KeyAgency\AssetUsage\Support\Runs;
use KeyAgency\AssetUsage\Support\Settings;
use KeyAgency\AssetUsage\Usage\Containers;
use KeyAgency\AssetUsage\Usage\Reference;
use KeyAgency\AssetUsage\Usage\Unused;
use Statamic\Facades\Asset;
use Statamic\Facades\Site;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\CpController;
use Statamic\Support\Str;

/**
 * Files with the same contents. The page drives the work in short requests:
 * it repeats the scan until every file is read, and merges one copy at a time.
 */
class DuplicatesController extends CpController
{
    use AuthorizesAssetUsage;

    private const PER_PAGE = 25;

    private const SCAN_SECONDS = 5;

    public function index()
    {
        $this->authorizeView();

        return Inertia::render('asset-usage::Duplicates', [
            'icon' => NavIcon::svg(),
            'canDelete' => $this->canDeleteDuplicates(),
            'trashDays' => Settings::trashDays(),
            'multisite' => Site::hasMultiple(),
            'siteTitles' => Site::all()->mapWithKeys(fn ($site) => [$site->handle() => $site->name()])->all(),
            'showsContainer' => count($this->containers()) > 1,
            'scanUrl' => cp_route('asset-usage.duplicates.scan'),
            'listUrl' => cp_route('asset-usage.duplicates.list'),
            'mergeUrl' => cp_route('asset-usage.duplicates.merge'),
            'usageUrl' => cp_route('asset-usage.index'),
            'compressionPageUrl' => Settings::compressionEnabled() && $this->canCompress() ? cp_route('asset-usage.compression') : null,
            'duplicatesUrl' => cp_route('asset-usage.duplicates'),
            'missingUrl' => cp_route('asset-usage.missing'),
            'logUrl' => $this->canViewLog() ? cp_route('asset-usage.log') : null,
        ]);
    }

    public function scan(Request $request): array
    {
        $this->authorizeView();
        Runs::raiseTimeLimit();

        return (new Duplicates)->scan($this->containers(), self::SCAN_SECONDS, $request->boolean('restart'));
    }

    public function list(Request $request): array
    {
        $this->authorizeView();

        $duplicates = new Duplicates;
        $groups = $duplicates->groups($this->containers());
        $bytes = fn (array $assets) => (int) reset($assets)->size() * (count($assets) - 1);

        usort($groups, fn (array $a, array $b) => $bytes($b) <=> $bytes($a) ?: strcmp(array_key_first($a), array_key_first($b)));

        $total = count($groups);
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($lastPage, max(1, (int) $request->input('page', 1)));
        $offset = ($page - 1) * self::PER_PAGE;
        $unused = Unused::make();

        return [
            'data' => array_map(fn (array $assets) => $this->group($assets, $unused), array_slice($groups, $offset, self::PER_PAGE)),
            'totals' => [
                'groups' => $total,
                'copies' => array_sum(array_map(count(...), $groups)) - $total,
                'bytes' => array_sum(array_map($bytes, $groups)),
                'unreadable' => $duplicates->unreadable($this->containers()),
            ],
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => self::PER_PAGE,
                'total' => $total,
                'from' => $total ? $offset + 1 : null,
                'to' => $total ? min($offset + self::PER_PAGE, $total) : null,
            ],
            'has_usage_data' => $unused->hasUsageData(),
        ];
    }

    public function merge(Request $request)
    {
        $this->authorizeDuplicates();

        $ids = $request->validate([
            'keep' => ['required', 'string'],
            'remove' => ['required', 'string', 'different:keep'],
        ]);

        $keep = $this->find($ids['keep']);
        $copy = $this->find($ids['remove']);

        if (! $keep || ! $copy) {
            return response()->json(['message' => __('asset-usage::messages.errors.asset_missing')], 404);
        }

        abort_unless($keep->container()->handle() === $copy->container()->handle(), 422);
        abort_unless(User::current()->can('view', $keep->container()) && User::current()->can('delete', $copy), 403);

        Runs::raiseTimeLimit();

        try {
            $reason = (new Merger)->merge($keep, $copy);
        } catch (MergeFailed $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return ['removed' => $reason === null, 'message' => $reason];
    }

    /** @param  array<string, \Statamic\Contracts\Assets\Asset>  $assets */
    private function group(array $assets, Unused $unused): array
    {
        $index = $unused->index();
        $altText = new AltText;

        /*
         * The one to suggest: first a file that can't go anyway, then the most
         * used, one with an alt text, the oldest, and the shortest path
         * (`photo.jpg` over `photo-1.jpg`).
         */
        $rank = fn ($asset) => [
            -Merger::fixed($index->for($asset->id())),
            -$index->countFor($asset->id()),
            $altText->state($asset) === 'present' ? 0 : 1,
            $asset->lastModified()->timestamp,
            strlen($asset->path()),
            $asset->path(),
        ];

        uasort($assets, fn ($a, $b) => $rank($a) <=> $rank($b));

        $first = reset($assets);

        return [
            'keep' => $first->id(),
            'size' => Str::fileSizeForHumans($first->size(), 0),
            'container_title' => $first->container()->title(),
            'files' => array_values(array_map(fn ($asset) => [
                'id' => $asset->id(),
                'path' => $asset->path(),
                'extension' => $asset->extension(),
                'edit_url' => $asset->editUrl(),
                'thumbnail' => $asset->isImage() ? $asset->thumbnailUrl('small') : null,
                'last_modified' => $asset->lastModified()->diffForHumans(),
                'alt' => $asset->get(AltText::FIELD),
                'count' => $index->countFor($asset->id()),
                'usages' => array_map(fn ($usage) => $usage->toDisplayArray(), $index->for($asset->id())),
                'blocker' => $this->blocker($asset, $unused),
            ], $assets)),
        ];
    }

    /** Why this file can't go, for the page to say so before anything is merged. */
    private function blocker($asset, Unused $unused): ?string
    {
        if (! User::current()->can('delete', $asset)) {
            return __('statamic::error.unauthorized');
        }

        $fixed = Merger::fixed($unused->index()->for($asset->id()));

        return $unused->protection($asset)
            ?? ($fixed ? trans_choice('asset-usage::messages.duplicates.fixed', $fixed, ['count' => $fixed]) : null);
    }

    /** @return string[] */
    private function containers(): array
    {
        return Containers::enabled()
            ->filter(fn ($container) => User::current()->can('view', $container))
            ->map(fn ($container) => $container->handle())
            ->values()
            ->all();
    }

    private function find(string $id)
    {
        $reference = Reference::parse($id);

        return $reference && Containers::includes($reference->container) ? Asset::find($id) : null;
    }
}
