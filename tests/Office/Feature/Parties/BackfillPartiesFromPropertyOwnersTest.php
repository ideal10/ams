<?php

namespace Tests\Office\Feature\Parties;

use App\Enums\IdType;
use App\Enums\TenantFeature;
use App\Office\Enums\Parties\PartyLinkIssue;
use App\Office\Enums\Parties\PersonType;
use App\Office\Models\Parties\Party;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyOwner;
use Database\Factories\Office\Models\Parties\PartyFactory;
use Database\Factories\Office\Models\Treasury\Ledger\TaxpayerAccountFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyOwnerFactory;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class BackfillPartiesFromPropertyOwnersTest extends TenantTestCase
{
    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        $this->enableTenantFeatures(TenantFeature::Parties);
        $this->property = PropertyFactory::new()->create();
    }

    public function test_owners_are_linked_by_normalized_number_to_a_new_local_party_named_by_the_newest_copy(): void
    {
        $old = $this->owner(2020, 'PEREZ JUAN', 'cc', '1.006');
        $new = $this->owner(2024, 'PEREZ GOMEZ JUAN CARLOS', 'cc', '1006');
        $company = $this->owner(2024, 'ACME S.A.S.', 'nit', '900.123.456-7');

        $this->backfill('3 owner(s) linked, 2 part(ies) created, 0 owner(s) flagged');

        $party = Party::where('identification_number', '1006')->sole();
        $this->assertSame(['PEREZ GOMEZ JUAN CARLOS', IdType::CC, PersonType::Natural], [$party->name, $party->identification_type, $party->person_type]);
        $this->assertSame([$party->id, $party->id], [$old->fresh()->party_id, $new->fresh()->party_id]);
        $this->assertSame(['PEREZ JUAN', '1.006'], [$old->fresh()->name, $old->fresh()->identification_number], 'Each yearly copy keeps its own name and number.');

        $acme = Party::where('identification_number', '900123456')->sole();
        $this->assertSame([PersonType::Legal, 'ACME S.A.S.', $acme->id], [$acme->person_type, $acme->business_name, $company->fresh()->party_id]);
        $this->assertFalse($acme->isLinkedToFinanciero(), 'Property tax never creates third parties in Financiero.');
        Http::assertNothingSent();
    }

    public function test_placeholders_type_conflicts_and_far_names_stay_unlinked_for_review(): void
    {
        $blank = $this->owner(2024, 'SIN DOCUMENTO', 'x', '123456');
        $zeros = $this->owner(2024, 'CEROS', 'cc', '0000');
        $short = $this->owner(2024, 'CORTO', 'cc', '12');
        $cc = $this->owner(2024, 'ANA', 'cc', '5005');
        $nit = $this->owner(2023, 'ANA', 'nit', '5005');
        $existing = PartyFactory::new()->create(['identification_number' => '7007', 'name' => 'MARIA LOPEZ']);
        $match = $this->owner(2024, 'LOPEZ MARIA', 'cc', '7007');
        $other = $this->owner(2023, 'JUAN RODRIGUEZ', 'cc', '7007');

        $this->backfill('1 owner(s) linked, 0 part(ies) created, 6 owner(s) flagged');

        foreach ([$blank, $zeros, $short] as $owner) {
            $this->assertSame([null, PartyLinkIssue::PlaceholderIdentification], [$owner->fresh()->party_id, $owner->fresh()->party_link_issue]);
        }
        $this->assertSame(PartyLinkIssue::IdentificationTypeConflict, $cc->fresh()->party_link_issue);
        $this->assertSame(PartyLinkIssue::IdentificationTypeConflict, $nit->fresh()->party_link_issue);
        $this->assertSame([$existing->id, null], [$match->fresh()->party_id, $match->fresh()->party_link_issue]);
        $this->assertSame([null, PartyLinkIssue::NameMismatch], [$other->fresh()->party_id, $other->fresh()->party_link_issue]);
        $this->assertSame(1, Party::count());
    }

    public function test_taxpayer_accounts_are_linked_and_a_dry_run_writes_nothing(): void
    {
        $owner = $this->owner(2024, 'ANA', 'cc', '1006');
        $account = TaxpayerAccountFactory::new()->create(['taxpayer_identification' => '1006']);
        $stranger = TaxpayerAccountFactory::new()->create(['taxpayer_identification' => '2002']);

        $this->backfill('(dry run): 1 owner(s) linked, 1 part(ies) created', ['--dry-run' => true]);
        $this->assertSame(0, Party::count());
        $this->assertNull($owner->fresh()->party_id);

        $this->backfill('1 owner(s) linked, 1 part(ies) created, 0 owner(s) flagged, 1 taxpayer account(s) linked');
        $this->backfill('0 owner(s) linked, 0 part(ies) created, 0 owner(s) flagged, 0 taxpayer account(s) linked');

        $party = Party::sole();
        $this->assertSame([$party->id, $party->id, null], [$owner->fresh()->party_id, $account->fresh()->party_id, $stranger->fresh()->party_id]);
    }

    /**
     * Runs the command and enters the tenant again, which the command leaves.
     *
     * @param  array<string, mixed>  $options
     */
    private function backfill(string $output, array $options = []): void
    {
        $this->artisan('parties:backfill-property-owners', ['--tenant' => $this->tenant->id, ...$options])
            ->expectsOutputToContain($output)
            ->assertExitCode(0)
            ->run();

        tenancy()->initialize($this->tenant);
    }

    private function owner(int $year, string $name, string $type, string $number): PropertyOwner
    {
        return PropertyOwnerFactory::new()->create([
            'property_id' => $this->property->id,
            'fiscal_year' => $year,
            'name' => $name,
            'identification_type' => $type,
            'identification_number' => $number,
            'is_main' => true,
            'order' => 1,
        ]);
    }
}
