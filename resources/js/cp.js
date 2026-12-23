import AssetUsage from './pages/AssetUsage.vue'
import Compress from './pages/Compress.vue'
import Duplicates from './pages/Duplicates.vue'
import MissingFiles from './pages/MissingFiles.vue'
import AssetLog from './pages/AssetLog.vue'
import AssetUsageFieldtype from './fieldtypes/AssetUsageFieldtype.vue'
import AssetUsageIndexFieldtype from './fieldtypes/AssetUsageIndexFieldtype.vue'
import DeleteWarning from './components/DeleteWarning.vue'
import AssetUsageWidget from './widgets/AssetUsageWidget.vue'

Statamic.booting(() => {
    Statamic.$inertia.register('asset-usage::AssetUsage', AssetUsage)
    Statamic.$inertia.register('asset-usage::Compress', Compress)
    Statamic.$inertia.register('asset-usage::Duplicates', Duplicates)
    Statamic.$inertia.register('asset-usage::MissingFiles', MissingFiles)
    Statamic.$inertia.register('asset-usage::AssetLog', AssetLog)

    /**
     * The panel in the asset editor and the column in the asset browser. Both
     * come from the one `asset_usage` field the addon injects into every
     * enabled container's blueprint.
     */
    Statamic.$components.register('asset_usage-fieldtype', AssetUsageFieldtype)
    Statamic.$components.register('asset_usage-fieldtype-index', AssetUsageIndexFieldtype)

    // The name Actions\DeleteAsset::toArray() gives.
    Statamic.$components.register('asset-usage-delete-warning', DeleteWarning)

    // The name Widgets\AssetUsage::component() renders; a mismatch leaves the widget silently empty.
    Statamic.$components.register('asset-usage-widget', AssetUsageWidget)
})
