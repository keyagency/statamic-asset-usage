# Alt texts

`Support\AltText` decides which assets have an alt text (images and SVGs in a container whose blueprint has a text field `alt`) and whether it is missing. An image marked as decorative carries `alt_decorative: true` in its data; a filled in text wins over it. The Control Panel saves an asset per key, so the asset editor leaves that key alone. `usage=missing_alt` is a value of the usage filter, shared with the PDF, and runs last in `listedIds()` because it hydrates assets. `AltTextController` asks for Statamic's own `edit` permission and applies the field's validation rules.
