<?php

namespace KeyAgency\AssetUsage\Tests\Unit;

use KeyAgency\AssetUsage\Tests\TestCase;
use KeyAgency\AssetUsage\Usage\Containers;
use KeyAgency\AssetUsage\Usage\ReferenceExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class ReferenceExtractorTest extends TestCase
{
    private function extractor(array $files = ['img/photo.jpg', 'docs/report.pdf'], string $handle = 'assets'): ReferenceExtractor
    {
        $this->makeContainer($handle, $files);

        return new ReferenceExtractor(new Containers(Containers::enabled()));
    }

    /** @return string[] the asset ids that were found */
    private function ids(array $found): array
    {
        $ids = array_keys($found);
        sort($ids);

        return $ids;
    }

    #[Test]
    public function it_finds_a_bare_path_from_an_assets_field()
    {
        $found = $this->extractor()->extract(['hero' => 'img/photo.jpg']);

        $this->assertSame(['assets::img/photo.jpg'], $this->ids($found));
        $this->assertSame(['hero'], $found['assets::img/photo.jpg']);
    }

    #[Test]
    public function it_finds_bare_paths_in_a_multi_value_assets_field()
    {
        $found = $this->extractor()->extract([
            'gallery' => ['img/photo.jpg', 'docs/report.pdf'],
        ]);

        $this->assertSame(
            ['assets::docs/report.pdf', 'assets::img/photo.jpg'],
            $this->ids($found)
        );
        $this->assertSame(['gallery.0'], $found['assets::img/photo.jpg']);
        $this->assertSame(['gallery.1'], $found['assets::docs/report.pdf']);
    }

    #[Test]
    public function it_ignores_a_bare_path_that_is_not_a_real_asset()
    {
        $found = $this->extractor()->extract([
            'text' => 'img/does-not-exist.jpg',
        ]);

        $this->assertSame([], $found);
    }

    #[Test]
    public function it_finds_an_explicit_asset_reference_from_a_link_field()
    {
        $found = $this->extractor()->extract([
            'download' => 'asset::assets::docs/report.pdf',
        ]);

        $this->assertSame(['assets::docs/report.pdf'], $this->ids($found));
        $this->assertSame(['download'], $found['assets::docs/report.pdf']);
    }

    #[Test]
    public function it_finds_a_statamic_url_in_a_markdown_string()
    {
        $found = $this->extractor()->extract([
            'body' => 'Read the [report](statamic://asset::assets::docs/report.pdf) first.',
        ]);

        $this->assertSame(['assets::docs/report.pdf'], $this->ids($found));
    }

    #[Test]
    public function it_finds_an_image_node_in_a_bard_field()
    {
        $found = $this->extractor()->extract([
            'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hello']]],
                ['type' => 'image', 'attrs' => ['src' => 'asset::assets::img/photo.jpg', 'alt' => 'A photo']],
            ],
        ]);

        $this->assertSame(['assets::img/photo.jpg'], $this->ids($found));
        $this->assertSame(['content.1.attrs.src'], $found['assets::img/photo.jpg']);
    }

    #[Test]
    public function it_finds_an_asset_link_mark_in_a_bard_field()
    {
        $found = $this->extractor()->extract([
            'content' => [[
                'type' => 'paragraph',
                'content' => [[
                    'type' => 'text',
                    'text' => 'the report',
                    'marks' => [[
                        'type' => 'link',
                        'attrs' => ['href' => 'asset::assets::docs/report.pdf'],
                    ]],
                ]],
            ]],
        ]);

        $this->assertSame(['assets::docs/report.pdf'], $this->ids($found));
    }

    #[Test]
    public function it_finds_references_nested_in_a_replicator_or_grid()
    {
        $found = $this->extractor()->extract([
            'blocks' => [
                ['type' => 'text_block', 'text' => 'Nothing here'],
                ['type' => 'image_block', 'image' => 'img/photo.jpg'],
            ],
        ]);

        $this->assertSame(['assets::img/photo.jpg'], $this->ids($found));
        $this->assertSame(['blocks.1.image'], $found['assets::img/photo.jpg']);
    }

    #[Test]
    public function it_finds_references_inside_a_bard_set()
    {
        $found = $this->extractor()->extract([
            'content' => [[
                'type' => 'set',
                'attrs' => [
                    'id' => 'abc',
                    'values' => ['type' => 'gallery', 'image' => 'img/photo.jpg'],
                ],
            ]],
        ]);

        $this->assertSame(['assets::img/photo.jpg'], $this->ids($found));
        $this->assertSame(['content.0.attrs.values.image'], $found['assets::img/photo.jpg']);
    }

    #[Test]
    public function it_records_every_field_a_single_asset_appears_in()
    {
        $found = $this->extractor()->extract([
            'hero' => 'img/photo.jpg',
            'og_image' => 'asset::assets::img/photo.jpg',
        ]);

        $this->assertSame(['hero', 'og_image'], $found['assets::img/photo.jpg']);
    }

    #[Test]
    public function it_finds_a_plain_url_when_url_scanning_is_on()
    {
        $found = $this->extractor()->extract([
            'body' => '<p>See <img src="/assets/img/photo.jpg"> and https://example.com/assets/docs/report.pdf</p>',
        ]);

        $this->assertSame(
            ['assets::docs/report.pdf', 'assets::img/photo.jpg'],
            $this->ids($found)
        );
    }

    #[Test]
    public function it_ignores_plain_urls_when_url_scanning_is_off()
    {
        config(['statamic.asset-usage.scan_urls' => false]);

        $found = $this->extractor()->extract([
            'body' => '<img src="/assets/img/photo.jpg">',
        ]);

        $this->assertSame([], $found);
    }

    #[Test]
    public function it_ignores_urls_that_do_not_point_at_a_real_asset()
    {
        $found = $this->extractor()->extract([
            'body' => '<img src="/assets/img/deleted.jpg">',
        ]);

        $this->assertSame([], $found);
    }

    #[Test]
    public function it_reports_a_shared_path_for_every_container_that_holds_it()
    {
        $this->makeContainer('assets', ['img/photo.jpg']);
        $this->makeContainer('documents', ['img/photo.jpg'], '/documents');

        $extractor = new ReferenceExtractor(new Containers(Containers::enabled()));

        $found = $extractor->extract(['hero' => 'img/photo.jpg']);

        $this->assertSame(
            ['assets::img/photo.jpg', 'documents::img/photo.jpg'],
            $this->ids($found)
        );
    }

    #[Test]
    public function it_skips_containers_that_are_not_enabled()
    {
        config(['statamic.asset-usage.containers' => ['documents']]);

        $this->makeContainer('assets', ['img/photo.jpg']);
        $this->makeContainer('documents', ['docs/report.pdf'], '/documents');

        $extractor = new ReferenceExtractor(new Containers(Containers::enabled()));

        $found = $extractor->extract([
            'hero' => 'img/photo.jpg',
            'download' => 'asset::assets::img/photo.jpg',
            'manual' => 'docs/report.pdf',
        ]);

        $this->assertSame(['documents::docs/report.pdf'], $this->ids($found));
    }

    #[Test]
    public function it_does_not_treat_ids_dates_or_structural_keys_as_references()
    {
        $found = $this->extractor(['5c8e2d6f-6a9c-4c1e-9f3a-1b2c3d4e5f60'])->extract([
            'id' => '5c8e2d6f-6a9c-4c1e-9f3a-1b2c3d4e5f60',
            'updated_at' => '2026-07-30',
            'blueprint' => 'article',
            'updated_by' => '5c8e2d6f-6a9c-4c1e-9f3a-1b2c3d4e5f60',
        ]);

        $this->assertSame([], $found);
    }

    #[Test]
    public function it_handles_data_without_any_references()
    {
        $found = $this->extractor()->extract([
            'title' => 'Hello world',
            'count' => 3,
            'published' => true,
            'nothing' => null,
        ]);

        $this->assertSame([], $found);
    }

    public static function unusualFileNames(): array
    {
        $names = [
            'space' => 'img/my photo.jpg',
            'brackets' => 'img/photo-(1).jpg',
            'space and brackets' => 'img/photo (1).jpg',
            'square brackets' => 'docs/plan-[v2].pdf',
            'apostrophe' => "img/bob's.jpg",
            'ampersand' => 'img/a&b.jpg',
            'comma' => 'img/a,b.jpg',
            'accent' => 'img/café.jpg',
            'percent sign' => 'img/100%.jpg',
        ];

        $cases = [];

        foreach ($names as $label => $path) {
            $encoded = implode('/', array_map('rawurlencode', explode('/', $path)));
            $html = htmlspecialchars($path, ENT_QUOTES);

            $cases["{$label}: assets field"] = [$path, $path];
            $cases["{$label}: asset id"] = [$path, "assets::{$path}"];
            $cases["{$label}: link field"] = [$path, "asset::assets::{$path}"];
            $cases["{$label}: markdown"] = [$path, "Text ![x](statamic://asset::assets::{$path}) and more"];
            $cases["{$label}: encoded markdown"] = [$path, "Text ![x](statamic://asset::assets::{$encoded}) and more"];
            $cases["{$label}: bard html"] = [$path, "<a href=\"statamic://asset::assets::{$html}\">x</a>"];
            $cases["{$label}: url"] = [$path, "<img src=\"/assets/{$path}\" alt=\"x\">"];
            $cases["{$label}: encoded url"] = [$path, "<img src='/assets/{$encoded}' alt='x'>"];
            $cases["{$label}: escaped html url"] = [$path, "<img src=\"/assets/{$html}\" alt=\"x\">"];
            $cases["{$label}: url with a fragment"] = [$path, "/assets/{$path}#page=2"];
            $cases["{$label}: url with a query"] = [$path, "/assets/{$path}?v=2"];
            $cases["{$label}: url at the end of a sentence"] = [$path, "See https://example.com/assets/{$path}."];
            $cases["{$label}: url in json"] = [$path, json_encode(['src' => "/assets/{$path}"], JSON_UNESCAPED_UNICODE)];
        }

        return $cases;
    }

    #[Test]
    #[DataProvider('unusualFileNames')]
    public function it_finds_file_names_with_unusual_characters(string $path, string $value)
    {
        $found = $this->extractor([$path, 'img/other.jpg'])->extract(['field' => $value]);

        $this->assertSame(["assets::{$path}"], $this->ids($found));
    }

    #[Test]
    public function it_takes_the_longest_file_name_that_exists()
    {
        $extractor = $this->extractor(['img/photo', 'img/photo.jpg', 'img/photo.jpg.webp']);

        $this->assertSame(['assets::img/photo.jpg.webp'], $this->ids($extractor->extract(['a' => '/assets/img/photo.jpg.webp'])));
        $this->assertSame(['assets::img/photo.jpg'], $this->ids($extractor->extract(['a' => 'asset::assets::img/photo.jpg'])));
    }

    #[Test]
    public function it_ignores_a_missing_file_whose_name_starts_like_an_existing_one()
    {
        $extractor = $this->extractor(['img/photo', 'img/photo.jp']);

        $this->assertSame([], $extractor->extract([
            'a' => '/assets/img/photo-2.jpg',
            'b' => 'asset::assets::img/photo.jpg',
            'c' => '/assets/img/photo/deleted.jpg',
        ]));
    }

    #[Test]
    public function it_finds_every_reference_in_one_string()
    {
        $found = $this->extractor(['img/a (1).jpg', 'img/b.jpg', 'docs/c.pdf'])->extract([
            'body' => '![a](statamic://asset::assets::img/a (1).jpg) <img srcset="/assets/img/b.jpg 1x, /assets/docs/c.pdf 2x">',
        ]);

        $this->assertSame(['assets::docs/c.pdf', 'assets::img/a (1).jpg', 'assets::img/b.jpg'], $this->ids($found));
    }

    #[Test]
    public function it_finds_an_asset_in_a_field_named_like_a_structural_key()
    {
        $found = $this->extractor()->extract([
            'id' => 'img/photo.jpg',
            'type' => 'asset::assets::docs/report.pdf',
        ]);

        $this->assertSame(['assets::docs/report.pdf', 'assets::img/photo.jpg'], $this->ids($found));
    }

    #[Test]
    public function a_set_handle_is_not_a_reference()
    {
        $this->assertSame([], $this->extractor(['gallery'])->extract(['blocks' => [['id' => 'gallery', 'type' => 'gallery']]]));
    }
}
