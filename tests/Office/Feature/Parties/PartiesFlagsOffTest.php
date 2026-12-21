<?php

namespace Tests\Office\Feature\Parties;

use App\Enums\TenantFeature;
use App\Office\Exceptions\Parties\PartyWriteBlocked;
use App\Office\Models\Parties\Party;
use App\Office\Models\Treasury\PropertyOwner;
use App\Office\Services\Parties\PartySynchronizer;
use App\Office\Services\Parties\PartyWriter;
use Database\Factories\Office\Models\Parties\PartyFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyOwnerFactory;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Office\Feature\Parties\Concerns\FakesFinancieroTerceros;
use Tests\TenantTestCase;

/**
 * With `parties` off (the default) AMS writes nothing to `parties` or to
 * Financiero's `terceros`, calls nobody, and leaves property owners as they
 * are. With `parties` on and a Financiero that does not share its third
 * parties, only the AMS-only path works.
 */
class PartiesFlagsOffTest extends TenantTestCase
{
    use FakesFinancieroTerceros;

    protected function setUp(): void
    {
        parent::setUp();

        $this->financieroSharesTerceros();
        Http::fake();
    }

    public function test_the_writer_refuses_every_write(): void
    {
        $writer = app(PartyWriter::class);

        $this->assertBlocked('exceptions.office.parties.feature_off', fn () => $writer->save(['identification_number' => '1006', 'name' => 'ANA']));
        $this->assertBlocked('exceptions.office.parties.feature_off', fn () => $writer->saveLocal(['identification_number' => '1006', 'name' => 'ANA']));
        $this->assertBlocked('exceptions.office.parties.feature_off', fn () => $writer->ensureInFinanciero(PartyFactory::new()->make()));

        $this->assertSame(0, Party::count());
        Http::assertNothingSent();
    }

    public function test_the_synchronizer_and_its_command_call_nobody(): void
    {
        $party = PartyFactory::new()->create();

        $this->assertSame($party, app(PartySynchronizer::class)->refresh($party));
        $this->assertSame(['checked' => 0, 'updated' => 0, 'linked' => 0], app(PartySynchronizer::class)->synchronize());
        $this->artisan('parties:sync', ['--tenant' => $this->tenant->id])
            ->expectsOutputToContain('skipped, parties is off')
            ->assertExitCode(0);

        $this->assertNull($party->fresh()->financiero_synced_at);
        Http::assertNothingSent();
    }

    public function test_the_backfill_leaves_property_owners_alone(): void
    {
        $owner = PropertyOwnerFactory::new()->create(['property_id' => PropertyFactory::new()->create()->id, 'identification_number' => '1006', 'identification_type' => 'cc']);

        $this->artisan('parties:backfill-property-owners', ['--tenant' => $this->tenant->id])
            ->expectsOutputToContain('skipped, parties is off')
            ->assertExitCode(0);

        $this->assertSame(0, Party::count());
        $this->assertSame([null, null], [$owner->fresh()->party_id, $owner->fresh()->party_link_issue]);
        $this->assertFalse(PropertyOwner::whereNotNull('party_id')->exists());
        Http::assertNothingSent();
    }

    #[TestWith([0])]
    #[TestWith([1])]
    public function test_without_a_financiero_that_shares_them_only_the_ams_only_path_works(int $contract): void
    {
        $this->enableTenantFeatures(TenantFeature::Parties);
        $this->financieroSpeaks($contract);
        $writer = app(PartyWriter::class);

        $this->assertBlocked('exceptions.office.parties.financiero_without_terceros', fn () => $writer->save(['identification_number' => '1006', 'name' => 'ANA']));
        $party = $writer->saveLocal(['identification_type' => 'cc', 'identification_number' => '1.006', 'person_type' => 'natural', 'name' => 'ANA']);
        $this->assertBlocked('exceptions.office.parties.financiero_without_terceros', fn () => $writer->ensureInFinanciero($party));

        $this->assertSame('1006', $party->identification_number);
        $this->assertFalse($party->isLinkedToFinanciero());
        $this->assertSame($party, app(PartySynchronizer::class)->refresh($party));
        $this->artisan('parties:sync', ['--tenant' => $this->tenant->id])
            ->expectsOutputToContain('skipped, its Financiero does not share its third parties')
            ->assertExitCode(0);
        Http::assertNothingSent();
    }

    private function assertBlocked(string $key, callable $write): void
    {
        try {
            $write();
            $this->fail("Expected the write to be blocked ({$key}).");
        } catch (PartyWriteBlocked $e) {
            $this->assertSame($key, $e->translationKey());
        }
    }
}
