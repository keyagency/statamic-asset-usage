<?php

namespace KeyAgency\AssetUsage\Http\Controllers;

use Illuminate\Http\Request;
use KeyAgency\AssetUsage\Http\Controllers\Concerns\AuthorizesAssetUsage;
use KeyAgency\AssetUsage\Http\Controllers\Concerns\ListsAssets;
use KeyAgency\AssetUsage\Support\AltText;
use Statamic\Http\Controllers\CP\CpController;

class AltTextController extends CpController
{
    use AuthorizesAssetUsage, ListsAssets;

    /** Writes the alt text of one image, or marks it as one that needs none. */
    public function update(Request $request)
    {
        $this->authorizeView();

        $validated = $request->validate([
            'id' => ['required', 'string'],
            // An empty text clears it, and reaches us as null.
            'alt' => [$request->has('decorative') ? 'sometimes' : 'present', 'nullable', 'string'],
            'decorative' => ['sometimes', 'boolean'],
        ]);

        $altText = new AltText;
        $asset = $this->findEnabledAsset($validated['id']);

        abort_unless($asset && $altText->applies($asset), 404);
        $this->authorize('edit', $asset);

        if (array_key_exists('alt', $validated)) {
            $value = trim((string) $validated['alt']);

            // The site's own rules for the field, such as a maximum length.
            $asset->blueprint()->fields()->only(AltText::FIELD)->addValues([AltText::FIELD => $value])->validate();

            $saved = $altText->write($asset, $value);
        } else {
            $saved = $altText->markDecorative($asset, (bool) $validated['decorative']);
        }

        if (! $saved) {
            return response()->json(['message' => __('asset-usage::messages.errors.save_cancelled')], 409);
        }

        return ['alt_text' => $altText->toArray($asset)];
    }
}
