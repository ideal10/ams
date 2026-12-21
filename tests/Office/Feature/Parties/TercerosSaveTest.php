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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Office\Feature\Concerns\ReadsBridgeExamples;
use Tests\Office\Feature\Parties\Concerns\FakesFinancieroTerceros;
use Tests\TenantTestCase;

/**
 * The message that saves a third party, against its example in the contract.
 */
class TercerosSaveTest extends TenantTestCase
{
    use FakesFinancieroTerceros;
    use ReadsBridgeExamples;

    private Party $party;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures(TenantFeature::Parties);
        $this->financieroSharesTerceros();
        $request = self::example('terceros_save')['request'];
        $this->party = PartyFactory::new()->create([
            ...array_diff_key($request, array_flip(['document_type', 'expected_fingerprint', 'user_document'])),
            'identification_type' => IdType::CC, 'person_type' => PersonType::Natural, 'name' => 'ANA PEREZ', 'mobile_phone' => null,
            'financiero_id' => 1, 'financiero_linked_at' => now(), 'financiero_fingerprint' => $request['expected_fingerprint'],
        ]);
    }

    public function test_it_leaves_as_the_contract_says(): void
    {
        $example = self::example('terceros_save');
        Http::fake(['*' => Http::response($example['answers'][1]['body'])]);

        $this->save();

        Http::assertSent(function (Request $request) use ($example): bool {
            $this->assertStringEndsWith($example['path'], $request->url());
            $this->assertSame([$example['method'], $example['request']], [$request->method(), $request->data()]);
            $this->assertSame([$example['headers']['X-Bridge-Contract']], $request->header('X-Bridge-Contract'));
            $this->assertNotEmpty($request->header('X-Correlation-Id'));
            $this->assertFalse($request->hasHeader('Idempotency-Key'));

            return true;
        });
    }

    #[DataProvider('answers')]
    public function test_each_listed_answer_is_told_to_who_saves(string $name, ?string $blocked): void
    {
        $answer = collect(self::example('terceros_save')['answers'])->firstWhere('name', $name);
        Http::fake(['*' => Http::response($answer['body'], $answer['status'])]);

        try {
            $this->save();
            $this->assertNull($blocked);
        } catch (PartyWriteBlocked $e) {
            $this->assertSame("exceptions.office.parties.{$blocked}", $e->translationKey());
        }

        $tercero = $answer['body']['tercero'] ?? null;
        $this->assertSame(
            $tercero === null ? [null, 'CALLE 1'] : [$tercero['mobile_phone'], $tercero['address']],
            [$this->party->refresh()->mobile_phone, $this->party->address],
        );
        $this->assertSame($tercero['fingerprint'] ?? self::example('terceros_save')['request']['expected_fingerprint'], $this->party->financiero_fingerprint);
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function answers(): array
    {
        $blocked = [
            'created' => null,
            'updated' => null,
            'conflict' => 'financiero_changed',
            'token_missing' => 'financiero_rejected',
            'token_invalid' => 'financiero_rejected',
            'payload_invalid' => 'financiero_rejected',
            'internal' => 'financiero_unreachable',
            'database_unavailable' => 'financiero_unreachable',
        ];

        return collect(self::example('terceros_save')['answers'])
            ->mapWithKeys(fn (array $answer): array => [$answer['name'] => [$answer['name'], $blocked[$answer['name']]]])
            ->all();
    }

    private function save(): void
    {
        app(PartyWriter::class)->save(['mobile_phone' => '3000000000'], $this->party, '1000000002');
    }
}
