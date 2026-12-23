<?php

namespace Tests\Office\Feature\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\LocationKind;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLocation;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLocationTree;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLocationWriter;
use Illuminate\Database\UniqueConstraintViolationException;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\BuildsArchive;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\FakesOrganization;
use Tests\TenantTestCase;

class ArchiveLocationTest extends TenantTestCase
{
    use BuildsArchive, FakesOrganization;

    private ArchiveLocationWriter $writer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOfArchive();
        $this->actingAs($this->clerk(), 'office');
        $this->writer = app(ArchiveLocationWriter::class);
    }

    public function test_a_box_is_read_with_the_places_that_hold_it(): void
    {
        $deposit = $this->postJson(route('office.mipg.document_management.locations.store'), ['archive' => 'management', 'kind' => 'deposit', 'code' => '1', 'name' => 'Sótano'])->assertOk()->json('id');
        $box = $this->postJson(route('office.mipg.document_management.locations.store'), ['archive' => 'management', 'kind' => 'box', 'holder' => $deposit, 'code' => '15'])->assertOk()
            ->assertJsonPath('message', 'Guardado con el código 2.')->json('id');

        [$deposit, $box] = ArchiveLocation::query()->orderBy('number')->get()->all();
        $tree = app(ArchiveLocationTree::class);
        $this->assertSame('Depósito 1 (Sótano) / Caja 15', $tree->path($box->id));
        $this->assertSame(['15', '', ''], [$tree->box($box->id), $tree->box($deposit->id), $tree->path(null)]);
        $this->assertSame('15', $this->lastAudit()['attributes']['code']);
        $this->assertArrayNotHasKey('parent_key', $this->lastAudit()['attributes']);
    }

    public function test_the_holder_must_be_active_of_the_same_archive_and_of_a_higher_level(): void
    {
        $deposit = $this->place(LocationKind::Deposit, '1');
        $box = $this->place(LocationKind::Box, '1', $deposit);
        $central = $this->place(LocationKind::Deposit, '1', archive: ArchiveStage::Central);

        $this->assertRefused('no sirve', fn () => $this->place(LocationKind::Shelf, '1', $box));
        $this->assertRefused('no sirve', fn () => $this->place(LocationKind::Box, '2', $box));
        $this->assertRefused('no sirve', fn () => $this->place(LocationKind::Box, '2', $central));

        $this->writer->changeStatus($deposit, false);
        $this->assertRefused('no sirve', fn () => $this->place(LocationKind::Box, '2', $deposit));
    }

    public function test_a_code_is_not_repeated_in_the_same_place(): void
    {
        $deposit = $this->place(LocationKind::Deposit, '1');
        $this->place(LocationKind::Box, '1', $deposit);
        $box = $this->place(LocationKind::Box, '2', $deposit);

        $this->assertRefused('Ya existe', fn () => $this->place(LocationKind::Deposit, '1'));
        $this->putJson(route('office.mipg.document_management.locations.update', $box), ['code' => '1'])->assertUnprocessable()->assertJsonPath('error', 'Ya existe esa ubicación en el mismo lugar.');

        // The table refuses it too, for the outermost places as well.
        $this->expectException(UniqueConstraintViolationException::class);
        ArchiveLocation::create(['number' => 9, 'archive' => ArchiveStage::Management, 'kind' => LocationKind::Deposit, 'code' => '1']);
    }

    public function test_the_tree_goes_by_kind_and_natural_order(): void
    {
        $deposit = $this->place(LocationKind::Deposit, '1');
        $this->place(LocationKind::Box, '10', $deposit);
        $this->place(LocationKind::Box, '9', $deposit);
        $shelf = $this->place(LocationKind::Shelf, '2', $deposit);
        $inner = $this->place(LocationKind::Box, '1', $shelf);

        $this->assertSame(
            [['Depósito 1', 0], ['Estante 2', 1], ['Caja 1', 2], ['Caja 9', 1], ['Caja 10', 1]],
            array_map(fn (array $row): array => [$row['label'], $row['level']], app(ArchiveLocationTree::class)->all()),
        );

        $this->get(route('office.mipg.document_management.locations.show', $inner))->assertOk()
            ->assertInertia(fn ($page) => $page->component('mipg/document-management/locations/Form')
                ->where('location.holders', [['number' => $deposit->number, 'label' => 'Depósito 1'], ['number' => $shelf->number, 'label' => 'Estante 2']])
                ->where('neighbors', ['previous' => $shelf->number, 'next' => null]));
        $this->get(route('office.mipg.document_management.locations.show', 999))->assertNotFound();
    }

    public function test_only_the_code_and_the_name_change_and_an_inactive_one_is_not_offered(): void
    {
        $deposit = $this->place(LocationKind::Deposit, '1');

        $this->putJson(route('office.mipg.document_management.locations.update', $deposit), ['code' => 'A', 'name' => 'Nuevo', 'archive' => 'central'])->assertOk();
        $this->assertSame(['code' => 'A', 'name' => 'Nuevo'], $this->lastAudit()['attributes']);

        $this->putJson(route('office.mipg.document_management.locations.active_toggle', $deposit), ['is_active' => '0'])->assertOk();
        $this->assertSame([], app(ArchiveLocationTree::class)->active());
    }

    private function place(LocationKind $kind, string $code, ?ArchiveLocation $holder = null, ArchiveStage $archive = ArchiveStage::Management): ArchiveLocation
    {
        return $this->writer->create($archive, $kind, $holder?->number, $code, '');
    }
}
