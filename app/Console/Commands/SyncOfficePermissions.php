<?php

namespace App\Console\Commands;

use App\Office\Authorization\PermissionCatalogSynchronizer;
use Illuminate\Console\Command;
use Stancl\Tenancy\Concerns\HasATenantsOption;
use Stancl\Tenancy\Concerns\TenantAwareCommand;

class SyncOfficePermissions extends Command
{
    use HasATenantsOption, TenantAwareCommand;

    protected $signature = 'office:sync-permissions';

    protected $description = 'Sync the Office permission catalog and default roles into tenant databases';

    /**
     * The v0.1 name, kept so existing deploy scripts keep working.
     *
     * @var list<string>
     */
    protected $aliases = ['private:sync-permissions'];

    public function handle(): int
    {
        (new PermissionCatalogSynchronizer)->sync();

        $this->components->info('Permission catalog synced.');

        return self::SUCCESS;
    }
}
