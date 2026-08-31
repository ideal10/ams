<?php

namespace Tests\Admin\Unit;

use App\Shared\Services\AppConfig;
use Tests\TestCase;

class AppConfigTest extends TestCase
{
    public function test_for_client_reads_app_name_from_runtime_config(): void
    {
        config(['app.name' => 'AMS (Staging)']);

        $this->assertSame(['name' => 'AMS (Staging)'], AppConfig::forClient());
    }
}
