<?php

namespace Tests\Office\Feature;

use App\Console\Commands\MigrateDFU;
use App\Console\Commands\MigrateDfuPropertyTaxAgreements;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class DfuCommandsTest extends TestCase
{
    public function test_migrate_dfu_is_retired_and_hidden(): void
    {
        $command = Artisan::all()['migrate:dfu'];

        $this->assertInstanceOf(MigrateDFU::class, $command);
        $this->assertTrue($command->isHidden());
        $this->assertStringStartsWith('[Retired]', $command->getDescription());
    }

    public function test_running_migrate_dfu_warns_that_it_is_retired(): void
    {
        $this->artisan('migrate:dfu', ['--batch-size' => 0])
            ->expectsOutputToContain('migrate:dfu is retired')
            ->assertFailed();
    }

    public function test_the_financiero_agreement_backfill_lives_in_the_dfu_namespace(): void
    {
        $commands = Artisan::all();

        $this->assertInstanceOf(MigrateDfuPropertyTaxAgreements::class, $commands['dfu:property-tax-agreements']);
        $this->assertFalse($commands['dfu:property-tax-agreements']->isHidden());
        $this->assertSame($commands['dfu:property-tax-agreements'], $commands['migrate:dfu-property-tax-agreements'] ?? null);
    }
}
