<?php

namespace App\Console\Concerns;

use App\Models\Tenant;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * For commands that do something in every active entity, or in the one of
 * `--tenant`. An entity where it fails does not stop the others.
 */
trait WalksTenants
{
    /**
     * @param  callable(Tenant): void  $visit  runs inside the entity
     * @return int the command's exit code
     */
    private function walkTenants(callable $visit): int
    {
        $tenants = Tenant::query()
            ->when(
                $this->option('tenant'),
                fn ($query, string $id) => $query->where('id', $id),
                fn ($query) => $query->where('is_active', true),
            )
            ->get();

        if ($tenants->isEmpty() && $this->option('tenant')) {
            $this->error("There is no tenant {$this->option('tenant')}.");

            return self::FAILURE;
        }

        $failed = false;

        foreach ($tenants as $tenant) {
            try {
                tenancy()->initialize($tenant);

                $visit($tenant);
            } catch (Throwable $e) {
                $failed = true;

                Log::error("{$this->getName()} failed for tenant {$tenant->id}", ['exception' => $e]);
                $this->error("{$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
