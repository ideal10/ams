<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Office\Models\EntitySetting;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One-time copy of the settings that used to live in the central database
 * into each tenant database: the business columns of the central `tenants`
 * row go to the tenant's `entity_settings` row, and the tenant's central
 * `electronic_payment_settings` rows go to the tenant's own table.
 *
 * Both sides are read with the query builder, so the command does not depend
 * on the central columns being model attributes. Payment settings keep their
 * ids, timestamps and soft deletes, which keeps the central audit history
 * pointing at the same rows. Values already set in the tenant are kept
 * unless --force is given, so the command can be re-run safely after staff
 * edit the settings.
 */
class CopyTenantSettings extends Command
{
    /**
     * The `tenants` columns that move into `entity_settings`.
     *
     * @var list<string>
     */
    public const SETTING_COLUMNS = [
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

    protected $signature = 'tenants:copy-settings
        {--tenant=* : Tenant IDs to copy (default: every active tenant)}
        {--all : Include inactive tenants}
        {--force : Overwrite values already set in the tenant}';

    protected $description = "Copy each tenant's central business settings and payment settings into its tenant database";

    public function handle(): int
    {
        $tenants = match (true) {
            $this->option('tenant') !== [] => Tenant::whereIn('id', $this->option('tenant'))->get(),
            (bool) $this->option('all') => Tenant::all(),
            default => Tenant::where('is_active', true)->get(),
        };

        $this->reportOrphanPaymentSettings();

        $rows = [];
        $failed = false;

        foreach ($tenants as $tenant) {
            try {
                $copied = $this->copy($tenant, (bool) $this->option('force'));
                $rows[] = [$tenant->id, $copied === [] ? '—' : implode(', ', $copied)];
            } catch (Throwable $e) {
                $failed = true;
                $rows[] = [$tenant->id, 'failed: '.$e->getMessage()];
            } finally {
                tenancy()->end();
            }
        }

        $this->table(['Tenant', 'Copied'], $rows);

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<string> what was written, as column names and `payment_setting#id`
     */
    private function copy(Tenant $tenant, bool $overwrite): array
    {
        $central = DB::connection(config('tenancy.database.central_connection'));

        $source = (array) ($central->table('tenants')->where('id', $tenant->id)->first() ?? []);
        $payments = $central->table('electronic_payment_settings')->where('tenant_id', $tenant->id)->orderBy('id')->get();

        tenancy()->initialize($tenant);

        $copied = [];

        activity()->withoutLogging(function () use ($source, $payments, $overwrite, &$copied): void {
            $copied = [...$this->copySettings($source, $overwrite), ...$this->copyPaymentSettings($payments, $overwrite)];
        });

        if ($copied !== []) {
            activity('settings')
                ->event('imported')
                ->withProperties(['source' => 'tenants:copy-settings', 'copied' => $copied])
                ->log('imported');
        }

        return $copied;
    }

    /**
     * @param  array<string, mixed>  $source
     * @return list<string>
     */
    private function copySettings(array $source, bool $overwrite): array
    {
        $settings = EntitySetting::current();
        $copied = [];

        foreach (self::SETTING_COLUMNS as $column) {
            $value = $source[$column] ?? null;

            if (blank($value) || (! $overwrite && filled($settings->{$column}))) {
                continue;
            }

            $settings->{$column} = $value;
            $copied[] = $column;
        }

        if ($copied !== []) {
            $settings->save();
        }

        return $copied;
    }

    /**
     * @param  Collection<int, object>  $payments
     * @return list<string>
     */
    private function copyPaymentSettings(Collection $payments, bool $overwrite): array
    {
        $copied = [];

        foreach ($payments as $payment) {
            $exists = DB::table('electronic_payment_settings')->where('id', $payment->id)->exists();

            if ($exists && ! $overwrite) {
                continue;
            }

            DB::table('electronic_payment_settings')->upsert([[
                'id' => $payment->id,
                'type' => $payment->type,
                'is_active' => $payment->is_active,
                'settings' => $payment->settings,
                'deleted_at' => $payment->deleted_at,
                'created_at' => $payment->created_at,
                'updated_at' => $payment->updated_at,
            ]], ['id'], ['type', 'is_active', 'settings', 'deleted_at', 'created_at', 'updated_at']);

            $copied[] = "payment_setting#{$payment->id}";
        }

        return $copied;
    }

    /**
     * Central payment settings without a tenant, or with one that no longer
     * exists, have nowhere to go. They are reported and left in place.
     */
    private function reportOrphanPaymentSettings(): void
    {
        $orphans = DB::connection(config('tenancy.database.central_connection'))
            ->table('electronic_payment_settings')
            ->whereNull('tenant_id')
            ->orWhereNotIn('tenant_id', DB::connection(config('tenancy.database.central_connection'))->table('tenants')->select('id'))
            ->pluck('id');

        if ($orphans->isNotEmpty()) {
            $this->warn('Payment settings without an existing tenant were not copied: #'.$orphans->implode(', #'));
        }
    }
}
