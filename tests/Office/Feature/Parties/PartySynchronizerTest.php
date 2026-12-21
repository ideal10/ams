<?php

namespace Tests\Office\Feature\Parties;

use App\Enums\TenantFeature;
use App\Office\Models\Parties\Party;
use App\Office\Services\Parties\PartySynchronizer;
use Database\Factories\Office\Models\Parties\PartyFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Parties\Concerns\FakesFinancieroTerceros;
use Tests\TenantTestCase;

class PartySynchronizerTest extends TenantTestCase
{
    use FakesFinancieroTerceros;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures(TenantFeature::Parties);
        $this->financieroSharesTerceros();
    }

    public function test_the_scheduled_comparison_copies_changed_parties_and_links_local_ones(): void
    {
        $unchanged = PartyFactory::new()->linked('1')->create(['identification_number' => '1001', 'email' => 'same@x.co']);
        $changed = PartyFactory::new()->linked('2')->create(['identification_number' => '1002', 'email' => 'old@x.co']);
        $local = PartyFactory::new()->create(['identification_number' => '1003', 'email' => 'local@x.co']);
        $fingerprint = fn (string $digit): string => str_pad($digit, 64, '0');
        Http::fake([
            '*terceros-fingerprints*after=1002*' => Http::response(['items' => [
                ['identification_number' => '1003', 'fingerprint' => $fingerprint('3')],
                ['identification_number' => '1004', 'fingerprint' => $fingerprint('4')],
            ], 'next_after' => null]),
            '*terceros-fingerprints*' => Http::response(['items' => [
                ['identification_number' => '1001', 'fingerprint' => $fingerprint('1')],
                ['identification_number' => '1002', 'fingerprint' => $fingerprint('9')],
            ], 'next_after' => '1002']),
            '*terceros-records*' => fn (Request $request) => Http::response(['items' => collect($this->requestedNumbers($request))
                ->map(fn (string $number): array => $this->tercero(['identification_number' => $number, 'email' => "{$number}@financiero.co", 'fingerprint' => $fingerprint($number === '1002' ? '9' : '3')]))
                ->all()]),
        ]);

        $summary = app(PartySynchronizer::class)->synchronize();

        $this->assertSame(['checked' => 3, 'updated' => 1, 'linked' => 1], $summary);
        $this->assertSame('same@x.co', $unchanged->fresh()->email);
        $this->assertSame(['1002@financiero.co', $fingerprint('9')], [$changed->fresh()->email, $changed->fresh()->financiero_fingerprint]);
        $this->assertSame('1003@financiero.co', $local->fresh()->email);
        $this->assertTrue($local->fresh()->isLinkedToFinanciero());
        $this->assertSame(3, Party::count(), 'Third parties AMS has no party for are not imported.');
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'terceros-records') && in_array('1001', $this->requestedNumbers($request), true));
    }

    public function test_the_command_reports_each_tenant(): void
    {
        Http::fake(['*terceros-fingerprints*' => Http::sequence()
            ->push(['items' => [], 'next_after' => null])
            ->push(['error' => 'down'], 500)]);

        $this->artisan('parties:sync', ['--tenant' => $this->tenant->id])
            ->expectsOutputToContain('0 compared, 0 updated, 0 linked')
            ->assertExitCode(0);

        $this->artisan('parties:sync', ['--tenant' => $this->tenant->id])->assertExitCode(1);
    }

    public function test_a_refresh_on_use_copies_a_change_and_keeps_the_copy_when_financiero_is_down(): void
    {
        $party = PartyFactory::new()->linked('1')->create(['identification_number' => '1006', 'email' => 'old@x.co']);

        Http::fake(['*terceros-records*' => Http::sequence()
            ->push(['items' => [$this->tercero(['email' => 'new@x.co'])]])
            ->push(null, 500)]);

        app(PartySynchronizer::class)->refresh($party);
        $this->assertSame(['new@x.co', str_repeat('a', 64)], [$party->fresh()->email, $party->fresh()->financiero_fingerprint]);

        $this->assertSame('new@x.co', app(PartySynchronizer::class)->refresh($party->fresh())->email);
    }

    /**
     * @return list<string>
     */
    private function requestedNumbers(Request $request): array
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return array_values((array) ($query['identification_numbers'] ?? []));
    }
}
