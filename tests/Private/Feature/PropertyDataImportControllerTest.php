<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\ProcessPropertyDataImport;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyDataImportResult;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TenantTestCase;

class PropertyDataImportControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = PrivateUserFactory::new()->create();
    }

    public function test_index_renders(): void
    {
        PropertyDataImportResult::create(['type' => 'igac_r1', 'file' => 'x', 'filename' => 'x.txt']);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_data_imports.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/property-data-imports/Index')
            ->has('imports.data', 1)
        );
    }

    public function test_financiero_igac_update_link_opens_the_imports(): void
    {
        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.predial_igac_updates.index'))
            ->assertRedirect(route('private.treasury.property_data_imports.index'));
    }

    public function test_store_uploads_file_and_dispatches_job(): void
    {
        Queue::fake();
        Storage::fake('local');

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_data_imports.store'), [
                'type' => 'igac_r1',
                'file' => UploadedFile::fake()->create('igac_r1_2026.txt', 10),
            ]);

        $result = PropertyDataImportResult::firstOrFail();
        $response->assertRedirect(route('private.treasury.property_data_imports.show', $result));

        $this->assertEquals('igac_r1', $result->type);
        $this->assertEquals('igac_r1_2026.txt', $result->filename);
        $this->assertEquals('pending', $result->status);
        Storage::assertExists($result->file);
        Queue::assertPushed(ProcessPropertyDataImport::class);
    }

    public function test_store_rejects_invalid_type(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_data_imports.store'), [
                'type' => 'bogus',
                'file' => UploadedFile::fake()->create('x.txt', 1),
            ]);

        $response->assertSessionHasErrors('type');
    }

    public function test_show_renders_with_details(): void
    {
        $result = PropertyDataImportResult::create(['type' => 'igac_r1', 'file' => 'x', 'filename' => 'x.txt']);
        $result->details()->create(['line' => 1, 'cadastral_code' => 'ABC']);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_data_imports.show', $result));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/property-data-imports/Show')
            ->has('details.data', 1)
        );
    }

    /**
     * @param  array<string, string>  $query
     */
    private function showImport(PropertyDataImportResult $result, array $query = []): TestResponse
    {
        return $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_data_imports.show', ['importResult' => $result, ...$query]))
            ->assertOk();
    }

    private function importWithDetails(string $status): PropertyDataImportResult
    {
        $result = PropertyDataImportResult::create(['type' => 'igac_r1', 'file' => 'x', 'filename' => 'x.txt']);
        $result->forceFill(['status' => $status])->save();
        $result->details()->create(['line' => 1, 'cadastral_code' => 'AAA111', 'owner_name' => 'JUAN PEREZ']);
        $result->details()->create(['line' => 2, 'cadastral_code' => 'BBB222', 'owner_name' => 'ANA GOMEZ']);
        $result->details()->create(['line' => 3, 'exception' => 'Longitud de línea inválida: 9']);

        return $result;
    }

    public function test_show_lists_every_line_while_the_import_is_processing(): void
    {
        $this->showImport($this->importWithDetails('processing'))
            ->assertInertia(fn ($page) => $page
                ->where('filters.type', 'all')
                ->has('details.data', 3)
                ->where('detail_counts', ['all' => 3, 'ok' => 2, 'error' => 1])
            );
    }

    public function test_show_lists_nothing_by_default_once_completed(): void
    {
        $this->showImport($this->importWithDetails('completed'))
            ->assertInertia(fn ($page) => $page
                ->where('filters.type', 'none')
                ->has('details.data', 0)
            );
    }

    public function test_show_lists_only_errors_by_default_when_completed_with_errors(): void
    {
        $this->showImport($this->importWithDetails('completed_with_errors'))
            ->assertInertia(fn ($page) => $page
                ->where('filters.type', 'error')
                ->has('details.data', 1)
                ->where('details.data.0.line', 3)
            );
    }

    public function test_show_lists_only_errors_by_default_when_failed(): void
    {
        $this->showImport($this->importWithDetails('failed'))
            ->assertInertia(fn ($page) => $page->where('filters.type', 'error'));
    }

    public function test_show_applies_an_explicit_type_filter(): void
    {
        $this->showImport($this->importWithDetails('completed'), ['type' => 'ok'])
            ->assertInertia(fn ($page) => $page
                ->where('filters.type', 'ok')
                ->has('details.data', 2)
            );
    }

    public function test_show_falls_back_to_the_default_for_an_unknown_type(): void
    {
        $this->showImport($this->importWithDetails('completed'), ['type' => 'bogus'])
            ->assertInertia(fn ($page) => $page->where('filters.type', 'none'));
    }

    public function test_show_searches_by_cadastral_code_owner_message_or_line(): void
    {
        $result = $this->importWithDetails('completed');

        $this->showImport($result, ['type' => 'all', 'search' => 'bbb'])
            ->assertInertia(fn ($page) => $page->has('details.data', 1)->where('details.data.0.line', 2));

        $this->showImport($result, ['type' => 'all', 'search' => 'perez'])
            ->assertInertia(fn ($page) => $page->has('details.data', 1)->where('details.data.0.line', 1));

        $this->showImport($result, ['type' => 'all', 'search' => 'Longitud'])
            ->assertInertia(fn ($page) => $page->has('details.data', 1)->where('details.data.0.line', 3));

        $this->showImport($result, ['type' => 'all', 'search' => '3'])
            ->assertInertia(fn ($page) => $page->has('details.data', 1)->where('details.data.0.line', 3));
    }
}
