# Settings and update scripts

Namespace `KeyAgency\AssetUsage\` → `src/`. Config is merged/published under the `statamic.asset-usage` key (`config/asset-usage.php`), read through `Support\Settings` rather than `config()` calls scattered around.

## Scanned types

`scanned_types` is read as the complete set (`Settings::scans()`): a type that isn't listed is off. Laravel merges that config key as a whole, so a published config with one type means one type, and a config published before you added a type leaves that type off in that site. `DoctorCommand` names the keys a site's config is missing. Adding a scanned type means four things together: `config/asset-usage.php`, `Settings::SCANNABLE_TYPES`, an `item_type` label in every lang file, and an update script in `src/UpdateScripts/` (autoloaded by `AddonServiceProvider::bootUpdateScripts()`, no registration needed) that adds the key to already-published configs. Those scripts list the types they introduce explicitly rather than reading `SCANNABLE_TYPES`, so a type a site left out on purpose is never silently re-added.

## Update scripts

- **Every new config key gets an update script**, even one `Settings` has a fallback for. A key a site can't see in its published config is a key it doesn't know it has. One script per release, listing that release's keys by hand; don't write a generic "sync whatever is missing from the shipped config", which would put back keys a site deliberately deleted. Insert through `UpdateScripts\Concerns\InsertsIntoConfig`, which first adds the comma a hand-edited last entry may lack; without it the published config no longer parses.
- **An update script's `isUpdatingTo()` version has to be the version you actually tag.** `isUpdatingTo('1.1.0')` never fires on a release tagged 1.0.2, and it fails silently: the script is registered, `shouldUpdate()` just answers false and nobody hears about it. Adding a config key makes the release a minor one for this reason alone. Check the gate against the CHANGELOG heading before tagging.
