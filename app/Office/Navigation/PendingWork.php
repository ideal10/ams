<?php

namespace App\Office\Navigation;

use App\Enums\TenantFeature;
use App\Office\Enums\Treasury\PropertyMutationStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\PropertyDataImportResult;
use App\Office\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use Closure;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * Counters of work waiting on staff, shown on the dashboard and on their
 * module's landing page. A counter is only computed for users who can open
 * the page it links to. A counter whose query fails (say, a tenant that has
 * not run a migration yet) is reported and comes back as `null` instead of
 * breaking the page. Labels live in `lang/es_CO/office.php` under
 * `pending_work.{key}`.
 *
 * @phpstan-type Counter array{key: string, module: string, label: string, count: int|null, href: string}
 */
class PendingWork
{
    /**
     * Days a failed import keeps being reported.
     */
    public const FAILED_IMPORT_DAYS = 30;

    public function __construct(private NavigationBuilder $navigation) {}

    /**
     * @return list<Counter>
     */
    public function for(Authorizable $user, ?string $module = null): array
    {
        $counters = [];

        foreach ($this->definitions() as $definition) {
            if ($module !== null && $definition['module'] !== $module) {
                continue;
            }

            if (isset($definition['feature']) && ! $definition['feature']->active()) {
                continue;
            }

            if (! $this->navigation->canReach($user, $definition['route'])) {
                continue;
            }

            $counters[] = [
                'key' => $definition['key'],
                'module' => $definition['module'],
                'label' => __('office.pending_work.'.$definition['key']),
                'count' => rescue($definition['count'], null),
                'href' => route($definition['route'], $definition['query'], false),
            ];
        }

        return $counters;
    }

    /**
     * @return list<array{key: string, module: string, route: string, query: array<string, string>, count: Closure(): int, feature?: TenantFeature}>
     */
    private function definitions(): array
    {
        $treasury = 'office.treasury.';

        return [
            [
                'key' => 'property_mutation_drafts',
                'module' => 'treasury',
                'route' => $treasury.'property_mutations.index',
                'query' => ['status' => PropertyMutationStatus::DRAFT->value],
                'count' => fn (): int => PropertyMutation::query()->where('status', PropertyMutationStatus::DRAFT)->count(),
            ],
            [
                'key' => 'failed_property_imports',
                'module' => 'treasury',
                'route' => $treasury.'property_data_imports.index',
                'query' => [],
                'count' => fn (): int => PropertyDataImportResult::query()
                    ->where('status', 'failed')
                    ->where('created_at', '>=', now()->subDays(self::FAILED_IMPORT_DAYS))
                    ->count(),
            ],
            [
                'key' => 'unposted_forgiveness_vouchers',
                'module' => 'treasury',
                'route' => $treasury.'forgiveness.index',
                'query' => [],
                'count' => fn (): int => Forgiveness::query()->notAnnulled()->whereNotNull('financiero_sync_error')->count(),
            ],
            [
                'key' => 'unposted_exemption_vouchers',
                'module' => 'treasury',
                'route' => $treasury.'exemptions.index',
                'query' => [],
                'count' => fn (): int => Exemption::query()->notAnnulled()->whereNotNull('financiero_sync_error')->count(),
            ],
            [
                'key' => 'financiero_postings_needing_attention',
                'module' => 'treasury',
                'route' => $treasury.'financiero_postings.index',
                'feature' => TenantFeature::FinancieroPostingLog,
                'query' => ['attention' => '1'],
                'count' => fn (): int => FinancieroPosting::query()->needingAttention()->count(),
            ],
            [
                'key' => 'unrecorded_ledger_events',
                'module' => 'treasury',
                'route' => $treasury.'taxpayer_accounts.index',
                'feature' => TenantFeature::TreasuryLedger,
                'query' => [],
                'count' => fn (): int => LedgerEvent::query()->overdue()->count(),
            ],
        ];
    }
}
