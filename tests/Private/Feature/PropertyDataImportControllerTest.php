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
}
