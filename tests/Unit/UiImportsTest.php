<?php

namespace KeyAgency\AssetUsage\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Statamic's components are looked up in the browser, so one that the
 * installed version doesn't have builds fine and then renders nothing. CI runs
 * this on 6.0.0 as well, which is where that shows.
 */
class UiImportsTest extends TestCase
{
    #[Test]
    public function every_component_exists_in_the_installed_statamic()
    {
        $package = __DIR__.'/../../vendor/statamic/cms/resources/dist-package/src/ui.js';

        if (! is_file($package)) {
            $this->markTestSkipped('This Statamic comes without its UI package.');
        }

        preg_match_all('/\w+/', file_get_contents($package), $available);
        $checked = 0;

        foreach (Finder::create()->files()->in(__DIR__.'/../../resources/js') as $file) {
            preg_match_all("/import \{([^}]*)\} from '@statamic\/cms\/ui'/", $file->getContents(), $imports);

            foreach (array_filter(array_map('trim', explode(',', implode(',', $imports[1])))) as $name) {
                $this->assertContains($name, $available[0], "{$file->getRelativePathname()} imports {$name}");
                $checked++;
            }
        }

        $this->assertGreaterThan(0, $checked);
    }
}
