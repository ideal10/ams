<?php

namespace Tests\Office\Feature\Parties;

use App\Enums\IdType;
use App\Enums\TenantFeature;
use App\Office\Enums\Parties\PersonType;
use App\Office\Exceptions\Parties\PartyWriteBlocked;
use App\Office\Models\Parties\Party;
use App\Office\Services\Parties\PartyWriter;
use Database\Factories\Office\Models\Parties\PartyFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Parties\Concerns\FakesFinancieroTerceros;
use Tests\TenantTestCase;

class PartyWriterTest extends TenantTestCase
{
    use FakesFinancieroTerceros;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures(TenantFeature::Parties);
        $this->financieroSharesTerceros();
    }

    public function test_a_new_party_is_written_to_financiero_first_then_copied_with_its_ams_only_fields(): void
    {
        Http::fake(['*terceros-save*' => $this->saved(isNew: true)]);

        $party = app(PartyWriter::class)->save([
            'identification_type' => IdType::CC,
            'identification_number' => '1.006',
            'person_type' => PersonType::Natural,
            'name' => 'Ana Perez',
            'first_name' => 'Ana',
            'first_surname' => 'Perez',
            'email' => 'ana@x.co',
            'phone' => null,
            'notes' => 'Prefers e-mail',
        ], userDocument: '1010');

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/terceros-save')
            && $request->method() === 'POST'
            && $request['identification_number'] === '1006'
            && $request['document_type'] === '13'
            && $request['person_type'] === 'natural'
            && $request['is_taxpayer'] === true
            && $request['user_document'] === '1010'
            && ! array_key_exists('phone', $request->data())
            && ! array_key_exists('notes', $request->data())
            && ! array_key_exists('expected_fingerprint', $request->data()));

        $party->refresh();
        $this->assertSame(['ANA PEREZ', 'ANA', '300', 'Prefers e-mail', 41, str_repeat('a', 64)], [
            $party->name, $party->first_name, $party->mobile_phone, $party->notes, $party->financiero_id, $party->financiero_fingerprint,
        ]);
        $this->assertTrue($party->isLinkedToFinanciero());
        $this->assertNotNull($party->financiero_synced_at);
    }

    public function test_an_update_sends_the_fingerprint_it_last_copied(): void
    {
        $party = PartyFactory::new()->linked('b')->create(['identification_number' => '1006']);
        Http::fake(['*terceros-save*' => $this->saved(['email' => 'new@x.co', 'fingerprint' => str_repeat('c', 64)])]);

        app(PartyWriter::class)->save(['email' => 'new@x.co'], $party);

        Http::assertSent(fn (Request $request) => $request['expected_fingerprint'] === str_pad('b', 64, '0') && $request['email'] === 'new@x.co');
        $this->assertSame(['new@x.co', str_repeat('c', 64)], [$party->fresh()->email, $party->fresh()->financiero_fingerprint]);
        $this->assertSame(1, Party::count());
    }

    public function test_a_party_changed_in_financiero_first_is_refreshed_and_the_write_refused(): void
    {
        $party = PartyFactory::new()->linked('b')->create(['identification_number' => '1006', 'email' => 'old@x.co', 'notes' => 'kept']);
        Http::fake(['*terceros-save*' => Http::response([...$this->refusal('data.conflict', 'changed'), 'tercero' => $this->tercero(['email' => 'theirs@x.co'])], 409)]);

        $this->assertBlocked('exceptions.office.parties.financiero_changed', fn () => app(PartyWriter::class)->save(['email' => 'mine@x.co', 'notes' => 'lost'], $party));

        $party->refresh();
        $this->assertSame(['theirs@x.co', 'kept', str_repeat('a', 64)], [$party->email, $party->notes, $party->financiero_fingerprint]);
    }

    public function test_financiero_refusing_or_unreachable_blocks_the_write_and_changes_nothing(): void
    {
        $party = PartyFactory::new()->create(['identification_number' => '1006', 'email' => 'old@x.co']);

        Http::fake(['*terceros-save*' => Http::sequence()
            ->push($this->refusal('data.payload_invalid', 'El campo E-mail es obligatorio.'), 422)
            ->push($this->refusal('temporary.internal', 'down'), 500)
            ->push(['ok' => true, 'outcome' => 'recorded'])
            ->pushFailedConnection()]);
        try {
            app(PartyWriter::class)->save(['email' => 'new@x.co'], $party);
            $this->fail('Expected a refusal.');
        } catch (PartyWriteBlocked $e) {
            $this->assertSame('exceptions.office.parties.financiero_rejected', $e->translationKey());
            $this->assertSame(['number' => '1006', 'reason' => 'El campo E-mail es obligatorio.'], $e->params());
        }

        foreach (['it failed', 'it did not say what it saved', 'nobody answered'] as $ignored) {
            $this->assertBlocked('exceptions.office.parties.financiero_unreachable', fn () => app(PartyWriter::class)->save(['email' => 'new@x.co'], $party));
        }

        $this->assertSame('old@x.co', $party->fresh()->email);
        $this->assertFalse($party->fresh()->isLinkedToFinanciero());
    }

    public function test_a_number_another_party_has_is_refused_before_calling_financiero(): void
    {
        PartyFactory::new()->create(['identification_number' => '1006']);
        $other = PartyFactory::new()->create(['identification_number' => '2002']);
        Http::fake();

        $this->assertBlocked('exceptions.office.parties.identification_taken', fn () => app(PartyWriter::class)->save(['identification_number' => '1006'], $other));
        $this->assertBlocked('exceptions.office.parties.identification_taken', fn () => app(PartyWriter::class)->saveLocal(['identification_number' => '1006'], $other));

        Http::assertNothingSent();
    }

    public function test_ensuring_a_local_party_in_financiero_links_the_one_it_has_or_creates_it(): void
    {
        $found = PartyFactory::new()->create(['identification_number' => '1006', 'email' => 'local@x.co']);
        $missing = PartyFactory::new()->create(['identification_number' => '2002']);
        Http::fake([
            '*terceros-records*identification_numbers%5B0%5D=1006*' => Http::response(['items' => [$this->tercero()]]),
            '*terceros-records*' => Http::response(['items' => []]),
            '*terceros-save*' => $this->saved(['identification_number' => '2002', 'financiero_id' => 42], isNew: true),
        ]);

        $linked = app(PartyWriter::class)->ensureInFinanciero($found);
        $created = app(PartyWriter::class)->ensureInFinanciero($missing);

        $this->assertSame(['ana@x.co', 41], [$linked->fresh()->email, $linked->fresh()->financiero_id], 'Financiero is the primary copy.');
        $this->assertSame(42, $created->fresh()->financiero_id);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/terceros-save') && $request['identification_number'] === '2002');
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/terceros-save') && $request['identification_number'] === '1006');
    }

    public function test_the_local_path_never_calls_financiero_and_keeps_a_linked_partys_shared_fields(): void
    {
        Http::fake();
        $linked = PartyFactory::new()->linked()->create(['identification_number' => '1006', 'name' => 'ANA PEREZ']);

        app(PartyWriter::class)->saveLocal(['identification_number' => '1006', 'name' => 'OTHER', 'notes' => 'local note']);
        $new = app(PartyWriter::class)->saveLocal(['identification_type' => IdType::NIT, 'identification_number' => '900.123.456', 'person_type' => PersonType::Legal, 'name' => 'ACME SAS']);

        $this->assertSame(['ANA PEREZ', 'local note'], [$linked->fresh()->name, $linked->fresh()->notes]);
        $this->assertSame(['900123456', 'ACME SAS'], [$new->identification_number, $new->name]);
        $this->assertFalse($new->isLinkedToFinanciero());
        Http::assertNothingSent();
    }

    /**
     * @return array<string, mixed>
     */
    private function refusal(string $code, string $message): array
    {
        return ['ok' => false, 'outcome' => null, 'code' => $code, 'retryable' => str_starts_with($code, 'temporary.'), 'message' => $message];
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
