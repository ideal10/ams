<?php

namespace App\Console\Commands;

use App\Private\Authorization\PermissionCatalogSynchronizer;
use Illuminate\Console\Command;
use Stancl\Tenancy\Concerns\HasATenantsOption;
use Stancl\Tenancy\Concerns\TenantAwareCommand;

class SyncPrivatePermissions extends Command
{
    use HasATenantsOption, TenantAwareCommand;

    protected $signature = 'private:sync-permissions';

    protected $description = 'Sync the Private permission catalog and default roles into tenant databases';

    public function handle(): int
    {
        (new PermissionCatalogSynchronizer)->sync();

        $this->components->info('Permission catalog synced.');

        return self::SUCCESS;
    }
}
