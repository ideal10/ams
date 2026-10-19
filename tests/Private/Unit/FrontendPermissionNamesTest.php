<?php

namespace Tests\Private\Unit;

use App\Private\Enums\Authorization\Permission;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * The Private frontend hides controls by permission name. A typo there would
 * silently hide a button from everyone (or show it to everyone), so every name
 * used in the Vue sources must exist in the permission catalog.
 */
class FrontendPermissionNamesTest extends TestCase
{
    public function test_every_permission_name_used_in_vue_sources_is_in_the_catalog(): void
    {
        $unknown = [];

        foreach (Finder::create()->files()->in(base_path('resources/js/private'))->name('*.vue')->name('*.ts') as $file) {
            preg_match_all('/(?:\bpermission="|\bcan\(\'|\bcanAny\(\[\')([a-z_]+\.[a-z_]+\.[a-z_]+)[\'"]/', $file->getContents(), $matches);

            foreach ($matches[1] as $name) {
                if (Permission::tryFrom($name) === null) {
                    $unknown[] = $file->getRelativePathname().': '.$name;
                }
            }
        }

        $this->assertSame([], $unknown);
    }

    public function test_the_scan_finds_the_permission_names_the_pages_use(): void
    {
        $found = 0;

        foreach (Finder::create()->files()->in(base_path('resources/js/private/pages'))->name('*.vue') as $file) {
            $found += preg_match_all('/\bpermission="[a-z_]+\.[a-z_]+\.[a-z_]+"|\bcan\(\'[a-z_]+\.[a-z_]+\.[a-z_]+\'\)/', $file->getContents());
        }

        $this->assertGreaterThan(40, $found);
    }
}
