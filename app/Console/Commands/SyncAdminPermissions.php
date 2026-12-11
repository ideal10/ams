<?php

namespace App\Console\Commands;

use App\Support\AdminPermissions;
use Illuminate\Console\Command;

class SyncAdminPermissions extends Command
{
    protected $signature = 'app:sync-admin-permissions';

    protected $description = 'Create the missing Admin permissions and the Super admin role in the central database (safe to run on every deploy)';

    public function handle(): int
    {
        AdminPermissions::sync();

        $this->components->info(count(AdminPermissions::all()).' Admin permissions in sync.');

        return self::SUCCESS;
    }
}
