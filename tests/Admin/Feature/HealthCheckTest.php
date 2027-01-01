<?php

namespace Tests\Admin\Feature;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_check_responds_up(): void
    {
        $this->getJson('/up')->assertOk()->assertExactJson(['status' => 'up']);
    }

    public function test_health_check_responds_down_when_a_diagnosis_fails(): void
    {
        config(['app.debug' => false]);

        Event::listen(DiagnosingHealth::class, fn () => throw new RuntimeException('database unreachable'));

        $this->getJson('/up')->assertInternalServerError()->assertExactJson(['status' => 'down']);
    }

    public function test_health_check_stays_reachable_during_maintenance(): void
    {
        // The default file would take the other parallel test processes down too.
        config(['app.maintenance' => ['driver' => 'cache', 'store' => 'array']]);
        $this->artisan('down');
        $this->assertTrue($this->app->isDownForMaintenance());

        try {
            $this->getJson('/up')->assertOk();
        } finally {
            $this->artisan('up');
        }
    }
}
