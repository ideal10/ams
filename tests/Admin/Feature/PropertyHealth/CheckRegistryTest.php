<?php

namespace Tests\Admin\Feature\PropertyHealth;

use App\Admin\Services\PropertyHealth\CheckRegistry;
use Tests\TenantTestCase;

class CheckRegistryTest extends TenantTestCase
{
    public function test_every_check_runs_on_an_empty_tenant(): void
    {
        $checks = (new CheckRegistry)->all();

        $this->assertNotEmpty($checks);

        foreach ($checks as $key => $check) {
            $this->assertSame($key, $check->key());
            $this->assertSame(0, $check->count(), "{$key} found something in an empty tenant");
            $this->assertSame(0, $check->findings(1, 25)->total(), "{$key} listed something in an empty tenant");
        }
    }

    public function test_every_check_is_filed_under_a_known_category_and_explains_itself(): void
    {
        foreach ((new CheckRegistry)->all() as $key => $check) {
            $this->assertArrayHasKey($check->category(), CheckRegistry::CATEGORIES, $key);
            $this->assertSame(['what', 'why', 'today', 'safe_to_ignore'], array_keys($check->explanation()), $key);
            $this->assertNotSame('', $check->title(), $key);
            $this->assertNotEmpty($check->columns(), $key);
        }
    }
}
