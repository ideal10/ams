<?php

namespace App\Console\Commands;

use App\Enums\IdType;
use App\Enums\TenantFeature;
use App\Models\Tenant;
use App\Office\Enums\Parties\PartyLinkIssue;
use App\Office\Enums\Parties\PersonType;
use App\Office\Models\Parties\Party;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\PropertyOwner;
use App\Office\Services\Parties\IdentificationNumber;
use App\Office\Services\Parties\NameSimilarity;
use App\Office\Services\Parties\PartyWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Links property owners (one copy per fiscal year) to parties by their
 * normalized identification number, creating local parties for the numbers
 * that have none (property tax never creates third parties in Financiero;
 * `parties:sync` links the ones Financiero already has). Then links taxpayer
 * accounts the same way.
 *
 * Left unlinked, with the reason in `property_owners.party_link_issue` for
 * staff to review: placeholder numbers, numbers seen with different
 * identification types, and owners whose name is far from the party's (or,
 * for a new party, from the newest owner copy, which names it).
 *
 * The owner copies keep their own name and number: documents and the bridge
 * read those. Idempotent: linked owners are skipped and issues are
 * recomputed on every run. Writes nothing to Financiero.
 */
class BackfillPartiesFromPropertyOwners extends Command
{
    protected $signature = 'parties:backfill-property-owners
        {--tenant= : Only process the given tenant ID (defaults to all active tenants)}
        {--dry-run : Count what would be linked and flagged without writing}';

    protected $description = 'Link property owners and taxpayer accounts to parties, creating local parties';

    /** @var array{linked: int, created: int, flagged: int, accounts: int} */
    private array $counts;

    public function handle(PartyWriter $writer): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::where('is_active', true)->get();

        $failed = 0;

        foreach ($tenants as $tenant) {
            if (! TenantFeature::Parties->active($tenant)) {
                $this->line("{$tenant->id}: skipped, ".TenantFeature::Parties->value.' is off');

                continue;
            }

            try {
                tenancy()->initialize($tenant);
                $this->counts = ['linked' => 0, 'created' => 0, 'flagged' => 0, 'accounts' => 0];

                $this->owners()->each(fn (Collection $owners, string $number) => $this->linkGroup($writer, (string) $number, $owners));
                $this->linkTaxpayerAccounts();

                $prefix = $this->option('dry-run') ? ' (dry run)' : '';
                $this->info("{$tenant->id}{$prefix}: {$this->counts['linked']} owner(s) linked, {$this->counts['created']} part(ies) created, {$this->counts['flagged']} owner(s) flagged, {$this->counts['accounts']} taxpayer account(s) linked");
            } catch (Throwable $e) {
                $failed++;

                Log::error("Backfilling parties failed for tenant {$tenant->id}", ['exception' => $e]);
                $this->error("{$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Unlinked owner copies (soft-deleted ones too: they are still history),
     * grouped by normalized number, newest year first in each group.
     *
     * @return Collection<string, Collection<int, PropertyOwner>>
     */
    private function owners(): Collection
    {
        return PropertyOwner::withTrashed()
            ->whereNull('party_id')
            ->orderByDesc('fiscal_year')
            ->orderByDesc('is_main')
            ->orderBy('order')
            ->get(['id', 'fiscal_year', 'name', 'identification_type', 'identification_number', 'is_main', 'order'])
            ->groupBy(fn (PropertyOwner $owner): string => IdentificationNumber::normalize($owner->identification_number, $owner->identification_type));
    }

    /**
     * @param  Collection<int, PropertyOwner>  $owners
     */
    private function linkGroup(PartyWriter $writer, string $number, Collection $owners): void
    {
        $types = $owners->pluck('identification_type')->filter()->reject(fn (IdType $type): bool => $type === IdType::BLANK)->unique(fn (IdType $type): string => $type->value)->values();

        $blank = $owners->every(fn (PropertyOwner $owner): bool => $owner->identification_type === IdType::BLANK);

        if ($blank || IdentificationNumber::isPlaceholder($number)) {
            $this->flag($owners, PartyLinkIssue::PlaceholderIdentification);

            return;
        }

        if ($types->count() > 1) {
            $this->flag($owners, PartyLinkIssue::IdentificationTypeConflict);

            return;
        }

        $party = Party::query()->where('identification_number', $number)->first();
        $reference = $party?->name ?? $owners->first()->name;
        [$close, $far] = $owners->partition(fn (PropertyOwner $owner): bool => NameSimilarity::isClose($owner->name, $reference));

        $this->flag($far, PartyLinkIssue::NameMismatch);

        if ($close->isEmpty()) {
            return;
        }

        if ($this->option('dry-run')) {
            $this->counts['created'] += $party === null ? 1 : 0;
            $this->counts['linked'] += $close->count();

            return;
        }

        DB::transaction(function () use ($writer, $number, $close, $party, $types): void {
            if ($party === null) {
                $type = $types->first() ?? IdType::CC;
                $legal = in_array($type, [IdType::NIT, IdType::FOREIGN_NIT], true);
                $name = trim((string) $close->first()->name);
                $party = $writer->saveLocal([
                    'identification_type' => $type,
                    'identification_number' => $number,
                    'person_type' => $legal ? PersonType::Legal : PersonType::Natural,
                    'name' => $name,
                    'business_name' => $legal ? $name : null,
                    'is_taxpayer' => true,
                ]);
                $this->counts['created']++;
            }

            PropertyOwner::withTrashed()->whereKey($close->modelKeys())->toBase()->update(['party_id' => $party->id, 'party_link_issue' => null]);
            $this->counts['linked'] += $close->count();
        });
    }

    /**
     * @param  Collection<int, PropertyOwner>  $owners
     */
    private function flag(Collection $owners, PartyLinkIssue $issue): void
    {
        if ($owners->isEmpty()) {
            return;
        }

        $this->counts['flagged'] += $owners->count();

        if (! $this->option('dry-run')) {
            PropertyOwner::withTrashed()->whereKey($owners->modelKeys())->toBase()->update(['party_link_issue' => $issue->value]);
        }
    }

    private function linkTaxpayerAccounts(): void
    {
        TaxpayerAccount::query()->whereNull('party_id')->lazyById()->each(function (TaxpayerAccount $account): void {
            $partyId = Party::query()->where('identification_number', IdentificationNumber::normalize($account->taxpayer_identification))->value('id');

            if ($partyId === null) {
                return;
            }

            $this->counts['accounts']++;

            if (! $this->option('dry-run')) {
                $account->party()->associate($partyId);
                $account->saveQuietly();
            }
        });
    }
}
