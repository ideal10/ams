<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gives every existing tenant its central entity, with both portals enabled
 * so nothing changes for the people already using them. The display name
 * comes from the tenant's name and the slug from its first subdomain.
 * Running it again only fills tenants that still have no entity.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = DB::table('tenants')
            ->whereNotIn('id', DB::table('entities')->whereNotNull('tenant_id')->select('tenant_id'))
            ->orderBy('created_at')
            ->get(['id', 'name', 'is_active']);

        foreach ($tenants as $tenant) {
            $domain = DB::table('domains')->where('tenant_id', $tenant->id)->orderBy('id')->value('domain');

            DB::table('entities')->insert([
                'id' => (string) Str::ulid(),
                'tenant_id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $this->uniqueSlug(Str::slug(Str::before((string) ($domain ?: $tenant->name), '.')) ?: 'entidad'),
                'is_active' => (bool) $tenant->is_active,
                'is_office_enabled' => true,
                'is_counter_enabled' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Backfilled rows cannot be told apart from entities created later, and
     * rolling back the table migration drops them anyway.
     */
    public function down(): void
    {
        //
    }

    private function uniqueSlug(string $slug): string
    {
        $candidate = $slug;

        for ($suffix = 2; DB::table('entities')->where('slug', $candidate)->exists(); $suffix++) {
            $candidate = "{$slug}-{$suffix}";
        }

        return $candidate;
    }
};
