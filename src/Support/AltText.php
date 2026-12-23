<?php

namespace KeyAgency\AssetUsage\Support;

use Statamic\Facades\User;

/**
 * The alt text of images in containers whose blueprint has an `alt` field. An
 * image that adds no information should have an empty one on purpose, so that
 * is recorded next to it under a key of its own.
 */
final class AltText
{
    public const FIELD = 'alt';

    public const DECORATIVE = 'alt_decorative';

    public const MISSING = 'missing';

    /** @var array<string, bool> container handle => whether its blueprint has the field */
    private array $containers = [];

    public function applies($asset): bool
    {
        if (! $asset->isImage() && ! $asset->isSvg()) {
            return false;
        }

        // Only text fields: anything else in there is not something this can write.
        return $this->containers[$asset->containerHandle()] ??= in_array(
            $asset->container()->blueprint()?->field(self::FIELD)?->type(),
            ['text', 'textarea'],
            true
        );
    }

    /** @return string|null missing, present or decorative; null for an asset without alt text */
    public function state($asset): ?string
    {
        return match (true) {
            ! $this->applies($asset) => null,
            $this->value($asset) !== '' => 'present',
            (bool) $asset->get(self::DECORATIVE) => 'decorative',
            default => self::MISSING,
        };
    }

    /** @return array{state: string, value: string, editable: bool}|null */
    public function toArray($asset): ?array
    {
        if (! $state = $this->state($asset)) {
            return null;
        }

        return [
            'state' => $state,
            'value' => $this->value($asset),
            'editable' => User::current()?->can('edit', $asset) ?? false,
        ];
    }

    /**
     * An empty text clears it.
     *
     * @return bool false when a listener cancelled it
     */
    public function write($asset, string $value): bool
    {
        $value === '' ? $asset->remove(self::FIELD) : $asset->set(self::FIELD, $value);
        $asset->remove(self::DECORATIVE);

        return $asset->save() !== false;
    }

    /** @return bool false when a listener cancelled it */
    public function markDecorative($asset, bool $decorative): bool
    {
        $asset->remove(self::FIELD);

        $decorative ? $asset->set(self::DECORATIVE, true) : $asset->remove(self::DECORATIVE);

        return $asset->save() !== false;
    }

    private function value($asset): string
    {
        $value = $asset->get(self::FIELD);

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
