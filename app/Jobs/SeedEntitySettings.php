<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Tenant;
use App\Office\Models\EntitySetting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Gives a new tenant database its single `entity_settings` row, with the
 * legal name defaulting to the entity's display name (the tenant name when it
 * has no entity yet). Entity staff fill in the rest in Office. It runs in the
 * tenant creation pipeline, after the database is migrated, so it also works
 * when the pipeline is queued.
 */
class SeedEntitySettings implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(protected Tenant $tenant) {}

    public function handle(): void
    {
        $name = $this->tenant->entityRecord()->value('name') ?? $this->tenant->name;

        $this->tenant->run(function () use ($name): void {
            if (EntitySetting::query()->doesntExist()) {
                EntitySetting::create(['entity' => $name]);
            }
        });
    }
}
