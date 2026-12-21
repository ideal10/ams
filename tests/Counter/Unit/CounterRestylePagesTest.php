<?php

namespace Tests\Counter\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Controllers render the same page names with `counter-restyle` on or off,
 * so every Bootstrap Counter page needs its Tailwind counterpart (and the
 * other way round), or a tenant with the flag on would get a blank page.
 */
class CounterRestylePagesTest extends TestCase
{
    public function test_every_counter_page_exists_in_both_designs(): void
    {
        $base = dirname(__DIR__, 3).'/resources/js/counter';

        $this->assertSame($this->pages("{$base}/pages"), $this->pages("{$base}/tailwind/pages"));
    }

    public function test_the_tailwind_pages_import_no_bootstrap_component_or_layout(): void
    {
        $base = dirname(__DIR__, 3).'/resources/js/counter/tailwind';

        foreach ((new Finder)->files()->in($base)->name('*.vue') as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '#@/counter/(components|layouts)/#',
                $file->getContents(),
                "{$file->getRelativePathname()} imports a Bootstrap Counter component or layout.",
            );
        }
    }

    /**
     * @return list<string>
     */
    private function pages(string $directory): array
    {
        $pages = [];

        foreach ((new Finder)->files()->in($directory)->name('*.vue') as $file) {
            $pages[] = str_replace('\\', '/', $file->getRelativePathname());
        }

        sort($pages);

        return $pages;
    }
}
