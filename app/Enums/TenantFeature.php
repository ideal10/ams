<?php

namespace App\Enums;

use App\Models\Tenant;
use Laravel\Pennant\Feature;

/**
 * Features a tenant turns on once it is ready for them, so code can reach
 * `main` and be deployed while every tenant keeps today's behaviour.
 *
 * Every feature is off until an operator turns it on for a tenant
 * (`tenants:feature`). `FEATURES_FORCE_OFF` (comma-separated values) turns
 * features off for every tenant, whatever was stored.
 *
 * Flags are scoped by the tenant id as a plain string, not the model, so a
 * stored flag survives the model being moved or given a morph alias.
 */
enum TenantFeature: string
{
    /** Writes the taxpayer account ledger and shows its screens. */
    case TreasuryLedger = 'treasury-ledger';

    /**
     * Reads the entity's business data and payment settings from its tenant
     * database and lets its staff edit them in Office. Off, they are read
     * from the central database and edited in Admin, as before. Both copies
     * are written either way, so the flag can be turned back off.
     */
    case TenantSettings = 'tenant-settings';

    /**
     * Shows the Counter (citizen portal) in the IDEAL.10 Tailwind design: the
     * `counter-tailwind` root view and bundle. Off, it keeps the Bootstrap
     * layout and pages, as before.
     */
    case CounterRestyle = 'counter-restyle';

    /**
     * Keeps the entity's people and organizations in `parties`, a copy of
     * Financiero's `terceros`: property owners and taxpayer accounts are
     * linked to them, and a scheduled comparison keeps them current. An old
     * Financiero does not share its `terceros`: then only what AMS keeps to
     * itself works. Off, nothing is written to `parties` or to `terceros`,
     * and every screen reads the yearly owner copies as before.
     */
    case Parties = 'parties';

    /**
     * AMS owns industry and commerce tax (ICA): its rules, registry,
     * declarations and payment slips, in `ica_tax_*`. Filing needs `parties`
     * (a taxpayer is a party) and `treasury-ledger`; its bookings wait until
     * the entity's Financiero can take them. Off, ICA stays in Financiero as
     * before: AMS only looks up its open liquidations for eCollect and relays
     * their payments.
     */
    case IcaTax = 'ica-tax';

    /**
     * Opens the document management module: retention schedules, archive
     * locations and files, loans, transfers and eliminations. It reads the
     * dependencies and who works in them from Financiero; the screens that need
     * them say so when it cannot answer. Off, the module does not exist and
     * Financiero is not asked.
     */
    case DocumentManagement = 'document-management';

    /**
     * Opens the internal audit module (MECI) and the processes of the entity,
     * which AMS owns from then on: Financiero keeps a copy, which it takes when
     * it can. Off, neither exists and Financiero is not asked.
     */
    case InternalAudit = 'internal-audit';

    /**
     * Opens the quality documents and the process map, and the processes they
     * belong to, as `internal-audit` does. The documents are copied from
     * Financiero, which has to be able to give them; its own stay as they
     * are. Off, they do not exist and Financiero is not asked.
     */
    case QualityDocuments = 'quality-documents';

    public function label(): string
    {
        return match ($this) {
            self::TreasuryLedger => 'Registro de cuenta del contribuyente',
            self::TenantSettings => 'Datos de la entidad en su propia base de datos',
            self::CounterRestyle => 'Nuevo diseño del portal ciudadano',
            self::Parties => 'Terceros compartidos con Financiero',
            self::IcaTax => 'Industria y comercio en AMS',
            self::DocumentManagement => 'Gestión documental',
            self::InternalAudit => 'Auditoría interna (MECI)',
            self::QualityDocuments => 'Documentos de calidad y mapa de procesos',
        };
    }

    /**
     * Features that must be on for this one to work: the Admin's feature
     * matrix warns when one is turned on without them.
     *
     * @return list<self>
     */
    public function requires(): array
    {
        return match ($this) {
            self::TreasuryLedger,
            self::TenantSettings,
            self::CounterRestyle,
            self::Parties,
            self::DocumentManagement,
            self::InternalAudit,
            self::QualityDocuments => [],
            self::IcaTax => [self::Parties, self::TreasuryLedger],
        };
    }

    /**
     * Features this one works without but should usually be turned on with:
     * the matrix shows a softer warning than for `requires()`.
     *
     * @return list<self>
     */
    public function recommends(): array
    {
        return match ($this) {
            self::TreasuryLedger,
            self::TenantSettings,
            self::CounterRestyle,
            self::Parties,
            self::DocumentManagement,
            self::InternalAudit,
            self::QualityDocuments,
            self::IcaTax => [],
        };
    }

    /**
     * Whether `FEATURES_FORCE_OFF` turns the feature off for every tenant.
     */
    public function forcedOff(): bool
    {
        return in_array($this->value, config('features.force_off', []), true);
    }

    /**
     * Whether the feature is on for the tenant (the current one by default).
     * Outside a tenant every feature is off.
     */
    public function active(?Tenant $tenant = null): bool
    {
        $tenant ??= tenant();

        if ($tenant === null || $this->forcedOff()) {
            return false;
        }

        return Feature::for(self::scope($tenant))->active($this->value);
    }

    public function activate(Tenant $tenant): void
    {
        Feature::for(self::scope($tenant))->activate($this->value);
    }

    public function deactivate(Tenant $tenant): void
    {
        Feature::for(self::scope($tenant))->deactivate($this->value);
    }

    /**
     * The features each tenant has on, by tenant id, in case order, loading
     * every stored flag of these tenants in one query.
     *
     * @param  iterable<Tenant>  $tenants
     * @return array<string, list<string>>
     */
    public static function activeByTenant(iterable $tenants): array
    {
        $tenants = collect($tenants);

        if ($tenants->isEmpty()) {
            return [];
        }

        Feature::for($tenants->map(fn (Tenant $tenant): string => self::scope($tenant))->all())
            ->load(array_column(self::cases(), 'value'));

        return $tenants->mapWithKeys(fn (Tenant $tenant): array => [
            $tenant->getTenantKey() => collect(self::cases())
                ->filter(fn (self $feature): bool => $feature->active($tenant))
                ->map(fn (self $feature): string => $feature->value)
                ->values()
                ->all(),
        ])->all();
    }

    /**
     * Every feature as the Admin screens show it: value, label, whether it
     * is forced off, and the features it needs or goes with.
     *
     * @return list<array{value: string, label: string, forcedOff: bool, requires: list<string>, recommends: list<string>}>
     */
    public static function options(): array
    {
        return array_map(fn (self $feature): array => [
            'value' => $feature->value,
            'label' => $feature->label(),
            'forcedOff' => $feature->forcedOff(),
            'requires' => array_map(fn (self $required): string => $required->value, $feature->requires()),
            'recommends' => array_map(fn (self $recommended): string => $recommended->value, $feature->recommends()),
        ], self::cases());
    }

    public static function scope(Tenant $tenant): string
    {
        return 'tenant:'.$tenant->getTenantKey();
    }

    /**
     * Registers every feature with Pennant, off by default.
     */
    public static function define(): void
    {
        foreach (self::cases() as $feature) {
            Feature::define($feature->value, fn (mixed $scope): bool => false);
        }
    }
}
