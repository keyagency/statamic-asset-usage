<?php

namespace KeyAgency\AssetUsage\Tests\Unit;

use KeyAgency\AssetUsage\Support\Defaults;
use KeyAgency\AssetUsage\Usage\Usage;
use KeyAgency\AssetUsage\Usage\UsageIndex;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * An asset used in more places than the index lists for it. The places past
 * the limit still count, or an asset that is in use becomes deletable.
 */
class UsageIndexTest extends TestCase
{
    private const ASSET = 'assets::img/logo.svg';

    #[After]
    public function resetDefaults(): void
    {
        Defaults::reset();
    }

    #[Test]
    public function an_asset_stays_used_when_every_listed_usage_is_gone()
    {
        $index = $this->index(['one', 'two', 'three']);

        $index->forget($this->usage('one')->itemKey());
        $index->forget($this->usage('two')->itemKey());

        $this->assertTrue($index->isUsed(self::ASSET));
        $this->assertSame(1, $index->countFor(self::ASSET));
        $this->assertSame([self::ASSET], $index->usedAssetIds());

        $index->forget($this->usage('three')->itemKey());

        $this->assertFalse($index->isUsed(self::ASSET));
        $this->assertSame(0, $index->countFor(self::ASSET));
        $this->assertSame([], $index->usedAssetIds());
    }

    #[Test]
    public function it_still_knows_after_being_stored_and_read_again()
    {
        $index = $this->index(['one', 'two', 'three']);

        $index->forget($this->usage('one')->itemKey());
        $index->forget($this->usage('two')->itemKey());

        $index = UsageIndex::fromArray(json_decode(json_encode($index->toArray()), true));

        $this->assertTrue($index->isUsed(self::ASSET));
    }

    #[Test]
    public function the_places_past_the_limit_are_counted_but_not_listed()
    {
        $index = $this->index(['one', 'two', 'three']);

        $this->assertCount(2, $index->for(self::ASSET));
        $this->assertSame(3, $index->countFor(self::ASSET));
    }

    #[Test]
    public function the_sites_past_the_limit_are_known()
    {
        $index = $this->index(['one', 'two']);
        $index->add(self::ASSET, $this->usage('three', 'nl'));
        $index->add(self::ASSET, $this->usage('four', null));

        $this->assertSame(['en', 'nl', null], $index->sitesFor(self::ASSET));
    }

    #[Test]
    public function every_field_of_an_item_counts_as_a_place()
    {
        $index = new UsageIndex;
        $index->add(self::ASSET, $this->usage('one', 'en', 'hero'));
        $index->add(self::ASSET, $this->usage('one', 'en', 'footer'));

        $this->assertSame(2, $index->countFor(self::ASSET));
    }

    #[Test]
    public function a_deleted_asset_is_forgotten_past_the_limit_too()
    {
        $index = $this->index(['one', 'two', 'three']);

        $index->forgetAsset(self::ASSET);

        $this->assertFalse($index->isUsed(self::ASSET));
    }

    /** An index that lists two usages per asset, holding one per given item. */
    private function index(array $items): UsageIndex
    {
        Defaults::$maxUsagesPerAsset = 2;

        $index = new UsageIndex;

        foreach ($items as $item) {
            $index->add(self::ASSET, $this->usage($item));
        }

        return $index;
    }

    private function usage(string $key, ?string $site = 'en', string $field = 'logo'): Usage
    {
        return new Usage('entry', $key, $site, ucfirst($key), null, $field);
    }
}
