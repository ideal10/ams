<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Copies what used to live in the central database into this tenant's own:
 * the business columns of the central `tenants` row go to `entity_settings`,
 * and the tenant's central `electronic_payment_settings` rows go to the
 * tenant's table, keeping their ids, timestamps and soft deletes.
 *
 * Safe to run again: a column that already has a value in the tenant is kept,
 * and a payment setting whose id the tenant has is left alone, so values
 * staff edited later are never overwritten. A tenant with no central row, or
 * one that is not initialized, gets nothing copied.
 */
return new class extends Migration
{
    /**
     * The `tenants` columns that move into `entity_settings`
     * (`App\Office\Models\EntitySetting::COLUMNS`, fixed here so the migration
     * keeps its meaning when the model changes).
     *
     * @var list<string>
     */
    private const COLUMNS = [
        'department',
        'entity',
        'identification_number',
        'identification_type',
        'slogan',
        'address',
        'email',
        'website',
        'phone_number',
        'bank_account',
        'payroll_operator',
        'persuasive_invoice_template',
    ];

    public function up(): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $tenantId = tenant()->getTenantKey();
        $central = DB::connection(config('tenancy.database.central_connection'));

        $this->copyBusinessData($central->table('tenants')->where('id', $tenantId)->first());

        if (Schema::connection($central->getName())->hasTable('electronic_payment_settings')) {
            $this->copyPaymentSettings($central->table('electronic_payment_settings')->where('tenant_id', $tenantId)->orderBy('id')->get());
        }
    }

    /**
     * Left in place: the copy is not undone, the central values stay as they were.
     */
    public function down(): void {}

    private function copyBusinessData(?object $source): void
    {
        if ($source === null) {
            return;
        }

        $values = array_filter(
            array_intersect_key((array) $source, array_flip(self::COLUMNS)),
            fn (mixed $value): bool => filled($value),
        );

        $existing = DB::table('entity_settings')->oldest('id')->first();

        if ($existing === null) {
            if ($values !== []) {
                DB::table('entity_settings')->insert([...$values, 'created_at' => now(), 'updated_at' => now()]);
            }

            return;
        }

        $missing = array_filter($values, fn (mixed $value, string $column): bool => blank($existing->{$column}), ARRAY_FILTER_USE_BOTH);

        if ($missing !== []) {
            DB::table('entity_settings')->where('id', $existing->id)->update([...$missing, 'updated_at' => now()]);
        }
    }

    /**
     * @param  iterable<int, object>  $payments
     */
    private function copyPaymentSettings(iterable $payments): void
    {
        foreach ($payments as $payment) {
            if (DB::table('electronic_payment_settings')->where('id', $payment->id)->exists()) {
                continue;
            }

            DB::table('electronic_payment_settings')->insert([
                'id' => $payment->id,
                'type' => $payment->type,
                'is_active' => $payment->is_active,
                'settings' => $payment->settings,
                'deleted_at' => $payment->deleted_at,
                'created_at' => $payment->created_at,
                'updated_at' => $payment->updated_at,
            ]);
        }
    }
};
