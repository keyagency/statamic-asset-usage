<?php

namespace KeyAgency\AssetUsage\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use KeyAgency\AssetUsage\Http\Controllers\Concerns\AuthorizesAssetUsage;
use KeyAgency\AssetUsage\Missing\MissingFiles;
use KeyAgency\AssetUsage\Support\NavIcon;
use KeyAgency\AssetUsage\Support\Runs;
use KeyAgency\AssetUsage\Support\Settings;
use KeyAgency\AssetUsage\Usage\IndexStore;
use KeyAgency\AssetUsage\Usage\Reference;
use Statamic\Facades\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Site;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\CpController;

/**
 * Content that refers to a file that doesn't exist. Read only: what should be
 * there instead is for a person to decide. Nothing is stored either, the page
 * reads the content on every visit, in requests of a few seconds.
 */
class MissingFilesController extends CpController
{
    use AuthorizesAssetUsage;

    private const SCAN_SECONDS = 5;

    /** How many files with the same name to name. */
    private const ELSEWHERE = 3;

    public function index()
    {
        $this->authorizeView();

        return Inertia::render('asset-usage::MissingFiles', [
            'icon' => NavIcon::svg(),
            'multisite' => Site::hasMultiple(),
            'siteTitles' => Site::all()->mapWithKeys(fn ($site) => [$site->handle() => $site->name()])->all(),
            // From the last index build, so only an estimate.
            'expected' => (new IndexStore)->meta()['items_scanned'] ?? null,
            'scanUrl' => cp_route('asset-usage.missing.scan'),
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

        $from = $request->validate([
            'from' => ['nullable', 'array:part,record,done'],
            'from.*' => ['integer', 'min:0'],
        ])['from'] ?? [];

        $missing = new MissingFiles;
        $result = $missing->scan(array_map(intval(...), $from), self::SCAN_SECONDS);
        $containers = [];
        $found = [];

        foreach ($result['found'] as ['id' => $id, 'usage' => $usage]) {
            $reference = Reference::parse($id);
            $container = $containers[$reference->container] ??= $this->container($reference->container);

            if ($container['visible']) {
                $found[] = [
                    'id' => $id,
                    'path' => $reference->path,
                    'container_title' => $container['title'],
                    'elsewhere' => $this->elsewhere($missing->sameName($reference), $containers),
                    'usage' => $usage->toDisplayArray(),
                ];
            }
        }

        return ['found' => $found, 'done' => $result['done'], 'next' => $result['next']];
    }

    /**
     * @param  string[]  $ids
     * @return array<int, array{path: string, container_title: string, edit_url: ?string}>
     */
    private function elsewhere(array $ids, array &$containers): array
    {
        $files = [];

        foreach ($ids as $id) {
            $reference = Reference::parse($id);
            $container = $containers[$reference->container] ??= $this->container($reference->container);

            if ($container['visible']) {
                $files[] = [
                    'path' => $reference->path,
                    'container_title' => $container['title'],
                    'edit_url' => Asset::find($id)?->editUrl(),
                ];
            }

            if (count($files) === self::ELSEWHERE) {
                break;
            }
        }

        return $files;
    }

    /** A container that is gone has no permission to check; its references can't work for anyone. */
    private function container(string $handle): array
    {
        $container = AssetContainer::findByHandle($handle);

        return [
            'title' => $container?->title() ?? $handle,
            'visible' => ! $container || (User::current()?->can('view', $container) ?? false),
        ];
    }
}
