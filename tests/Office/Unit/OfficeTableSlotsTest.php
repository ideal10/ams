<?php

namespace Tests\Office\Unit;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * UiTable finds the slot of a cell by the exact key of its column, so
 * `#cell-is-main` is silently ignored for the column `is_main`.
 */
class OfficeTableSlotsTest extends TestCase
{
    public function test_the_cell_slots_are_named_as_their_column_key(): void
    {
        $ignored = [];

        foreach (File::allFiles(resource_path('js/office')) as $file) {
            if ($file->getExtension() !== 'vue') {
                continue;
            }

            $source = $file->getContents();
            preg_match_all("/\bkey: '(\w+)'/", $source, $keys);
            preg_match_all('/#(?:cell|head|detail)-([a-z]+(?:-[a-z]+)+)\b/', $source, $slots);

            foreach ($slots[1] as $slot) {
                if (in_array(str_replace('-', '_', $slot), $keys[1], true)) {
                    $ignored[] = "{$file->getRelativePathname()}: {$slot}";
                }
            }
        }

        $this->assertSame([], $ignored);
    }
}
