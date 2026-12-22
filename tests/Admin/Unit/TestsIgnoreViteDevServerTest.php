<?php

namespace Tests\Admin\Unit;

use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

class TestsIgnoreViteDevServerTest extends TestCase
{
    public function test_a_running_vite_dev_server_is_not_seen_by_the_tests(): void
    {
        $this->assertNotSame(public_path('hot'), Vite::hotFile());
        $this->assertFalse(Vite::isRunningHot());
    }

    public function test_the_tests_use_the_localhost_hosts_whatever_the_dev_env_says(): void
    {
        $this->assertSame('http://localhost', config('app.url'));
        $this->assertContains('localhost', config('tenancy.central_domains'));
    }
}
