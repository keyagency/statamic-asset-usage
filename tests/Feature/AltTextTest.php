<?php

namespace KeyAgency\AssetUsage\Tests\Feature;

use Illuminate\Support\Facades\Event;
use KeyAgency\AssetUsage\ServiceProvider;
use KeyAgency\AssetUsage\Tests\TestCase;
use KeyAgency\AssetUsage\Usage\IndexBuilder;
use KeyAgency\AssetUsage\Usage\IndexStore;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Events\AssetSaving;
use Statamic\Facades\Asset;
use Statamic\Facades\Blink;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Role;
use Statamic\Facades\User;

class AltTextTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->makeContainer('assets', ['a.jpg', 'b.jpg', 'c.jpg', 'logo.svg', 'manual.pdf', 'unused.jpg']);
        $this->withAltField();
        $this->makeAsset('assets', 'b.jpg', ['alt' => 'A mountain']);
        $this->makeAsset('assets', 'c.jpg', ['alt' => '  ']);
        $this->makeEntry('home', ['title' => 'Home', 'images' => ['a.jpg', 'b.jpg', 'c.jpg', 'logo.svg', 'manual.pdf']]);
        $this->superUser();
        (new IndexBuilder(new IndexStore))->build();
    }

    private function withAltField(array $config = ['type' => 'text'], string $handle = 'alt'): void
    {
        Blueprint::make('assets')
            ->setNamespace('assets')
            ->setContents(['tabs' => ['main' => ['sections' => [['fields' => [['handle' => $handle, 'field' => $config]]]]]]])
            ->save();

        // A container keeps its blueprint for the rest of the request.
        Blink::flush();
    }

    private function listed(array $filters = ['usage' => 'missing_alt']): array
    {
        return $this->actingAs($this->superUser())
            ->getJson(cp_route('asset-usage.assets', $filters))
            ->assertOk()
            ->json('data');
    }

    private function save(array $data, $user = null)
    {
        return $this->actingAs($user ?? $this->superUser())->patchJson(cp_route('asset-usage.alt'), $data);
    }

    #[Test]
    public function the_filter_lists_used_images_without_alt_text()
    {
        $rows = $this->listed();

        $this->assertSame(['a.jpg', 'c.jpg', 'logo.svg'], array_column($rows, 'path'));
        $this->assertSame(['state' => 'missing', 'value' => '', 'editable' => true], $rows[0]['alt_text']);
    }

    #[Test]
    public function other_files_and_containers_without_the_field_have_no_alt_text()
    {
        $rows = collect($this->listed(['usage' => 'all']))->keyBy('path');

        $this->assertNull($rows['manual.pdf']['alt_text']);
        $this->assertSame('present', $rows['b.jpg']['alt_text']['state']);

        $this->withAltField(handle: 'caption');

        $this->assertSame([], $this->listed());
    }

    #[Test]
    public function an_alt_text_is_saved_without_touching_the_rest()
    {
        $this->makeAsset('assets', 'a.jpg', ['credit' => 'Robin']);

        $this->save(['id' => 'assets::a.jpg', 'alt' => ' Evening light '])
            ->assertOk()
            ->assertJson(['alt_text' => ['state' => 'present', 'value' => 'Evening light']]);

        $this->assertEquals(['credit' => 'Robin', 'alt' => 'Evening light'], Asset::find('assets::a.jpg')->data()->all());
        $this->assertSame(['c.jpg', 'logo.svg'], array_column($this->listed(), 'path'));
    }

    #[Test]
    public function an_image_can_be_marked_as_decorative_and_back()
    {
        $this->save(['id' => 'assets::c.jpg', 'decorative' => true])->assertOk()->assertJson(['alt_text' => ['state' => 'decorative']]);

        $this->assertSame(['alt_decorative' => true], Asset::find('assets::c.jpg')->data()->all());
        $this->assertSame(['a.jpg', 'logo.svg'], array_column($this->listed(), 'path'));

        $this->save(['id' => 'assets::c.jpg', 'decorative' => false])->assertOk()->assertJson(['alt_text' => ['state' => 'missing']]);
        $this->assertSame([], Asset::find('assets::c.jpg')->data()->all());
    }

    /** Also when it was filled in elsewhere, such as in the asset editor. */
    #[Test]
    public function an_alt_text_wins_over_the_mark()
    {
        $this->save(['id' => 'assets::a.jpg', 'decorative' => true]);
        Asset::find('assets::a.jpg')->set('alt', 'A lake')->save();
        $this->assertSame('present', collect($this->listed(['usage' => 'all']))->firstWhere('path', 'a.jpg')['alt_text']['state']);

        $this->save(['id' => 'assets::a.jpg', 'alt' => 'A river'])->assertOk();
        $this->assertSame(['alt' => 'A river'], Asset::find('assets::a.jpg')->data()->all());
    }

    #[Test]
    public function an_alt_text_can_be_cleared()
    {
        foreach (['', '  '] as $empty) {
            $this->save(['id' => 'assets::b.jpg', 'alt' => 'A mountain'])->assertOk();
            $this->save(['id' => 'assets::b.jpg', 'alt' => $empty])->assertOk()->assertJson(['alt_text' => ['state' => 'missing', 'value' => '']]);

            $this->assertSame([], Asset::find('assets::b.jpg')->data()->all());
        }

        $this->assertContains('b.jpg', array_column($this->listed(), 'path'));
    }

    #[Test]
    public function a_required_alt_text_cannot_be_cleared()
    {
        $this->withAltField(['type' => 'text', 'validate' => ['required']]);

        $this->save(['id' => 'assets::b.jpg', 'alt' => ''])->assertStatus(422)->assertJsonValidationErrors('alt');
        $this->assertSame('A mountain', Asset::find('assets::b.jpg')->get('alt'));
    }

    #[Test]
    public function the_rules_of_the_field_apply()
    {
        $this->withAltField(['type' => 'text', 'validate' => ['max:5']]);

        $this->save(['id' => 'assets::a.jpg', 'alt' => 'Too long'])->assertStatus(422)->assertJsonValidationErrors('alt');
        $this->assertNull(Asset::find('assets::a.jpg')->get('alt'));
        $this->save(['id' => 'assets::a.jpg'])->assertStatus(422);
    }

    #[Test]
    public function a_cancelled_save_is_reported()
    {
        Event::listen(AssetSaving::class, fn () => false);

        foreach ([['alt' => 'A lake'], ['decorative' => true]] as $change) {
            $this->save(['id' => 'assets::a.jpg'] + $change)
                ->assertStatus(409)
                ->assertJson(['message' => __('asset-usage::messages.errors.save_cancelled')]);
        }
    }

    #[Test]
    public function it_needs_statamics_permission_to_edit_the_asset()
    {
        Role::make('usage')->addPermission(['access cp', ServiceProvider::PERMISSION_VIEW, 'view assets assets'])->save();
        $user = tap(User::make()->email('robin@example.com')->assignRole('usage'))->save();

        $this->save(['id' => 'assets::a.jpg', 'alt' => 'A lake'], $user)->assertForbidden();
        $this->assertFalse($this->actingAs($user)->getJson(cp_route('asset-usage.assets', ['usage' => 'missing_alt']))->json('data.0.alt_text.editable'));

        Role::find('usage')->addPermission('edit assets assets')->save();
        $this->save(['id' => 'assets::a.jpg', 'alt' => 'A lake'], User::find($user->id()))->assertOk();
    }

    #[Test]
    public function only_images_in_enabled_containers_can_be_changed()
    {
        $this->save(['id' => 'assets::manual.pdf', 'alt' => 'A manual'])->assertNotFound();
        $this->save(['id' => 'assets::gone.jpg', 'alt' => 'Gone'])->assertNotFound();

        config(['statamic.asset-usage.containers' => ['other']]);
        $this->save(['id' => 'assets::a.jpg', 'alt' => 'A lake'])->assertNotFound();
    }
}
