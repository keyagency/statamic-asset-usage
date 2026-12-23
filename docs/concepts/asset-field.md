# Used in panel and column

One `asset_usage` field, injected into every enabled container's blueprint by `Listeners\InjectUsageField` on `AssetContainerBlueprintFound`, covers both places.

**Invariant: the field is `visibility: computed`, and that is what keeps it out of saved data.** `Fields::values()` (`src/Fields/Fields.php`) rejects computed fields unless `withComputedValues()` was called, and `AssetsController::update()` saves via `$fields->process()->values()`, which never calls it. `preProcess()` does call it, so the editor still sees the value. Change that visibility and every asset's `.meta` file gains an `asset_usage` key, and `UsageFieldTest::updating_an_asset_never_writes_the_field_into_its_data` is the guard.

The asset is read from `$this->field->parent()`: the editor sets it via `AssetContainer::blueprint($asset)`, the listing via `FolderAsset::values()`. Handle a non-Asset parent gracefully, because `setColumns()` resolves the blueprint with the *container* as parent.

## Sorting the column

`Field::isSortable()` returns false for computed fields, so only in the asset browser's listing requests (`BrowserController::folder`/`search`, see `InjectUsageField::sortsHere()`) the field is `read_only` instead, which makes the column sortable. Saving an asset is always another request, where it stays computed, so the invariant above holds. The Stache then sorts on an index built from `toQueryableValue()`, which returns the usage count, and caches it; `IndexStore::put()` drops it through `Usage\SortIndex::clear()` on every change. On the eloquent driver `orderBy('asset_usage')` would hit a database column that doesn't exist, so `SortIndex::supported()` keeps the column unsortable there.
