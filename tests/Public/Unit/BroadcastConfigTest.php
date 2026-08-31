<?php

namespace Tests\Public\Unit;

use App\Shared\Services\BroadcastConfig;
use Tests\TestCase;

class BroadcastConfigTest extends TestCase
{
    public function test_for_client_reads_from_runtime_broadcasting_config(): void
    {
        config([
            'broadcasting.connections.pusher.key' => 'test-key',
            'broadcasting.connections.pusher.options.cluster' => 'eu',
            'broadcasting.connections.pusher.options.host' => 'ws.example.com',
            'broadcasting.connections.pusher.options.port' => '6001',
            'broadcasting.connections.pusher.options.scheme' => 'https',
        ]);

        $this->assertSame([
            'key' => 'test-key',
            'cluster' => 'eu',
            'host' => 'ws.example.com',
            'port' => 6001,
            'scheme' => 'https',
        ], BroadcastConfig::forClient());
    }
}
