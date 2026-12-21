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
use Illuminate\Support\Arr;

/**
 * Gives a new tenant database its single `entity_settings` row, starting from
 * the business columns Admin filled in on the central row, with the legal
 * name defaulting to the entity's display name (the tenant name when it has
 * no entity yet). It runs in the tenant creation pipeline, after the database
 * is migrated, so it also works when the pipeline is queued.
 */
class SeedEntitySettings implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(protected Tenant $tenant) {}

    public function handle(): void
    {
        $values = array_filter(
            Arr::only($this->tenant->getAttributes(), EntitySetting::COLUMNS),
            fn (mixed $value): bool => filled($value),
        );
        $values['entity'] ??= $this->tenant->entityRecord()->value('name') ?? $this->tenant->name;

        $this->tenant->run(function () use ($values): void {
            if (EntitySetting::query()->doesntExist()) {
                EntitySetting::create($values);
            }
        });
    }
}
