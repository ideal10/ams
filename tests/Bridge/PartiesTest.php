<?php

namespace Tests\Bridge;

use App\Enums\IdType;
use App\Enums\TenantFeature;
use App\Office\Enums\Parties\PersonType;
use App\Office\Exceptions\Parties\PartyWriteBlocked;
use App\Office\Models\Parties\Party;
use App\Office\Services\Parties\PartySynchronizer;
use App\Office\Services\Parties\PartyWriter;
use Database\Factories\Office\Models\Parties\PartyFactory;
use PHPUnit\Framework\Attributes\Group;
use Tests\Bridge\Support\FinancieroApp;

/**
 * The people and organizations both applications share.
 */
#[Group('bridge')]
class PartiesTest extends BridgeTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures(TenantFeature::Parties);
    }

    protected function financiero(): FinancieroApp
    {
        return new FinancieroApp('createThirdParties');
    }

    public function test_a_party_is_created_and_changed_in_both(): void
    {
        $party = $this->save();
        $this->assertSame([['cedulanit' => '1006', 'email' => 'ana@example.com', 'contribuyente' => '1']], $this->terceros());
        $this->assertTrue($party->isLinkedToFinanciero());

        app(PartyWriter::class)->save(['email' => 'new@example.com'], $party);

        $this->assertSame(['new@example.com', 'new@example.com'], [$this->terceros()[0]['email'], $party->fresh()->email]);
    }

    public function test_what_changed_in_financiero_first_is_never_written_over(): void
    {
        $party = $this->save();
        $this->financiero->books->exec("UPDATE terceros SET direccion = 'CALLE 2'");

        $this->assertBlocked('financiero_changed', fn () => app(PartyWriter::class)->save(['address' => 'CALLE 3'], $party));
        $this->assertSame('CALLE 2', $party->fresh()->address);

        $this->financiero->books->exec("UPDATE terceros SET direccion = 'CALLE 4'");
        $local = PartyFactory::new()->create(['identification_number' => '2002']);
        $this->assertSame(['checked' => 1, 'updated' => 1, 'linked' => 0], app(PartySynchronizer::class)->synchronize());
        $this->assertSame('CALLE 4', $party->fresh()->address);
        $this->assertFalse($local->fresh()->isLinkedToFinanciero());
    }

    public function test_a_lost_answer_leaves_one_third_party_and_the_next_try_finds_it(): void
    {
        $this->toFinanciero->loseNextAnswerFrom('terceros-save');
        $this->assertBlocked('financiero_unreachable', $this->save(...));
        $this->assertSame(0, Party::count());

        $party = $this->save();

        $this->assertCount(1, $this->terceros());
        $this->assertTrue($party->isLinkedToFinanciero());
        $this->assertTrue($this->toFinanciero->isIntact());
    }

    private function save(): Party
    {
        return app(PartyWriter::class)->save([
            'identification_type' => IdType::CC, 'identification_number' => '1006', 'person_type' => PersonType::Natural, 'name' => 'ANA PEREZ',
            'first_name' => 'ANA', 'first_surname' => 'PEREZ', 'address' => 'CALLE 1', 'email' => 'ana@example.com',
            'department_code' => '41', 'municipality_code' => '001', 'tax_regime' => '2',
        ], userDocument: '1010');
    }

    /**
     * @return list<array<string, string|null>>
     */
    private function terceros(): array
    {
        return $this->financiero->rows('SELECT cedulanit, email, contribuyente FROM terceros');
    }

    private function assertBlocked(string $reason, callable $write): void
    {
        try {
            $write();
            $this->fail('The party was written.');
        } catch (PartyWriteBlocked $e) {
            $this->assertSame("exceptions.office.parties.{$reason}", $e->translationKey());
        }
    }
}
