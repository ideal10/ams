<?php

use App\Enums\AdminRoleName;
use App\Models\AdminUser;
use App\Support\AdminPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Before roles every admin user could do everything: they all start as
 * Super admin, so nobody loses access on deploy. A Super admin then lowers
 * whoever should have less from the Admin's users page.
 */
return new class extends Migration
{
    public function up(): void
    {
        AdminPermissions::sync();

        $roleId = app(PermissionRegistrar::class)->getRoleClass()::findByName(AdminRoleName::SuperAdmin->value, AdminRoleName::GUARD)->getKey();
        $modelType = (new AdminUser)->getMorphClass();

        DB::table('admin_users')->pluck('id')->each(fn (int $id) => DB::table(config('permission.table_names.model_has_roles'))->insertOrIgnore([
            'role_id' => $roleId,
            'model_type' => $modelType,
            'model_id' => $id,
        ]));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The role tables are dropped by the permission tables migration's down().
    }
};
