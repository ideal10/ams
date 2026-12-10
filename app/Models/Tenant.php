<?php

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Office\Models\EntitySetting;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * Tenant
 *
 * @property string $id
 * @property string $name
 * @property string $department
 * @property string|null $entity
 * @property string|null $identification_number
 * @property string|null $identification_type
 * @property string|null $slogan
 * @property string|null $address
 * @property string|null $email
 * @property string|null $website
 * @property string|null $phone_number
 * @property string|null $bank_account
 * @property string|null $payroll_operator The external payroll operator used by this tenant (e.g. SOI, Asopagos, Aportes en Línea)
 * @property string|null $persuasive_invoice_template The selected App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate case for this tenant's persuasive invoice PDF layout
 * @property string $created_at
 * @property string $updated_at
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use AuditsChanges, HasDatabase, HasDomains, HasFactory;

    public static function getCustomColumns(): array
    {
        return array_merge(parent::getCustomColumns(), [
            'name',
            'is_active',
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
            'created_at',
            'updated_at',
        ]);
    }

    /**
     * Business columns edited here (Admin's tenant form, while the tenant has
     * `tenant-settings` off) are copied into the tenant's own
     * `entity_settings` row, which copies its own edits back here; see
     * {@see EntitySetting}. A new tenant gets its row from `SeedEntitySettings`.
     */
    protected static function booted(): void
    {
        static::updated(function (self $tenant): void {
            $changes = Arr::only($tenant->getChanges(), EntitySetting::COLUMNS);

            // The creation pipeline saves a new tenant again before its
            // database exists; SeedEntitySettings copies its columns then.
            if ($changes !== [] && $tenant->database()->manager()->databaseExists($tenant->database()->getName())) {
                $tenant->run(fn () => EntitySetting::stored()->forceFill($changes)->saveQuietly());
            }
        });
    }

    /**
     * The central entity this tenant serves. Not named `entity` because the
     * tenant still has an `entity` column (its legal name), which would shadow
     * the relation until feature/tenant-settings moves that column out.
     *
     * @return HasOne<Entity, $this>
     */
    public function entityRecord(): HasOne
    {
        return $this->hasOne(Entity::class);
    }

    /**
     * Give the tenant its central entity, with both portals enabled, unless it
     * already has one. Same rules as the backfill migrations: the name comes
     * from the tenant, the slug from its first subdomain (or its name), and the
     * entity's subdomain is that first subdomain when no other entity has it.
     */
    public function provisionEntity(): Entity
    {
        if ($existing = $this->entityRecord()->first()) {
            return $existing;
        }

        $domain = $this->domains()->orderBy('id')->value('domain');
        $slug = Str::slug(Str::before((string) ($domain ?: $this->name), '.')) ?: 'entidad';
        $candidate = $slug;

        for ($suffix = 2; Entity::where('slug', $candidate)->exists(); $suffix++) {
            $candidate = "{$slug}-{$suffix}";
        }

        $subdomain = Entity::subdomainFromDomain($domain);

        $entity = $this->entityRecord()->create([
            'name' => (string) $this->name,
            'slug' => $candidate,
            'subdomain' => $subdomain !== null && Entity::where('subdomain', $subdomain)->doesntExist() ? $subdomain : null,
            'is_active' => (bool) ($this->is_active ?? true),
            'is_office_enabled' => true,
            'is_counter_enabled' => true,
        ]);
        $this->setRelation('entityRecord', $entity);

        return $entity;
    }

    public function electronicPaymentSettings(): HasMany
    {
        return $this->hasMany(ElectronicPaymentSetting::class);
    }

    /**
     * On-demand connection to the tenant's Financiero database.
     *
     * Financiero is a separate product AMS integrates with (not an AMS
     * version). Credentials come from the `legacy_database_credentials`
     * entry of the tenant data JSON (copied by the DFU migration from the
     * v0.1 `tenants.financiero_db` column), on top of the shared
     * `financiero` connection defaults.
     *
     * @param  array<string, mixed>  $config
     */
    public function legacyDatabase(array $config = []): ConnectionInterface
    {
        return DB::connectUsing(
            'tenant'.$this->id.'legacy',
            array_merge(
                config('database.connections.financiero'),
                $this->legacy_database_credentials ?? [],
                $config,
            ),
            true,
        );
    }

    public function legacyDatabaseClose(): void
    {
        DB::disconnect('tenant'.$this->id.'legacy');
    }

    protected function auditExcludedAttributes(): array
    {
        return ['data'];
    }
}
