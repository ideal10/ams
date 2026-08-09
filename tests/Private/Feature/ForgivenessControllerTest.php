<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Forgiveness;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

class ForgivenessControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
        $this->property = PropertyFactory::new()->create();
        Http::fake(['*' => Http::response(['ok' => true])]);
    }

    public function test_index_renders_with_forgiveness_records(): void
    {
        Forgiveness::create(['property_id' => $this->property->id, 'reason' => 'test', 'consecutive' => 1]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.forgiveness.index', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/forgiveness/Index')
            ->has('forgiveness.data', 1)
        );
    }

    public function test_create_renders(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.forgiveness.create', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/forgiveness/Create')
        );
    }

    public function test_store_requires_a_document(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.forgiveness.store', $this->property), [
                'years' => [2024],
                'reason' => 'Error catastral',
                'resolution_number' => 'RES-001',
                'amount' => 1000,
            ]);

        $response->assertSessionHasErrors('document');
        $this->assertSame(0, Forgiveness::count());
    }

    public function test_store_creates_forgiveness_and_persists_document(): void
    {
        Storage::fake('local');

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.forgiveness.store', $this->property), [
                'years' => [2023, 2024],
                'reason' => 'Error catastral',
                'resolution_number' => 'RES-001',
                'amount' => 1500.50,
                'document' => UploadedFile::fake()->create('resolucion.pdf', 100),
            ]);

        $forgiveness = Forgiveness::firstOrFail();
        $response->assertRedirect(route('private.treasury.properties.forgiveness.show', [$this->property, $forgiveness]));

        $this->assertSame($this->property->id, $forgiveness->property_id);
        $this->assertSame([2023, 2024], $forgiveness->years);
        $this->assertSame('RES-001', $forgiveness->resolution_number);
        $this->assertSame(1, $forgiveness->consecutive);
        $this->assertSame('resolucion.pdf', $forgiveness->document_filename);
        Storage::disk('local')->assertExists($forgiveness->document_path);
    }

    public function test_store_posts_the_real_amount_to_the_financiero_voucher_bridge(): void
    {
        Storage::fake('local');

        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.forgiveness.store', $this->property), [
                'years' => [2024],
                'reason' => 'Error catastral',
                'resolution_number' => 'RES-001',
                'amount' => 1500.50,
                'document' => UploadedFile::fake()->create('resolucion.pdf', 100),
            ]);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'forgiveness-vouchers')
            && $request['amount'] === 1500.50);
    }

    public function test_store_succeeds_even_if_financiero_bridge_is_unreachable(): void
    {
        Http::fake(['*' => Http::response(null, 500)]);
        Storage::fake('local');

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.forgiveness.store', $this->property), [
                'years' => [2024],
                'reason' => 'Error catastral',
                'resolution_number' => 'RES-001',
                'amount' => 500,
                'document' => UploadedFile::fake()->create('resolucion.pdf', 100),
            ]);

        $response->assertRedirect();
        $this->assertSame(1, Forgiveness::count());
    }

    public function test_download_document_streams_the_uploaded_file(): void
    {
        Storage::fake('local');
        $document = UploadedFile::fake()->create('resolucion.pdf', 100);
        $path = $document->store('forgiveness-proofs');

        $forgiveness = Forgiveness::create([
            'property_id' => $this->property->id,
            'reason' => 'test',
            'consecutive' => 1,
            'document_path' => $path,
            'document_filename' => 'resolucion.pdf',
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.forgiveness.document.download', [$this->property, $forgiveness]));

        $response->assertOk();
    }

    public function test_trashed_toggle_soft_deletes_then_restores(): void
    {
        $forgiveness = Forgiveness::create(['property_id' => $this->property->id, 'reason' => 'test', 'consecutive' => 1]);

        $response = $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.properties.forgiveness.trashed_toggle', [$this->property, $forgiveness]));

        $response->assertRedirect();
        $this->assertSoftDeleted('property_tax_forgiveness', ['id' => $forgiveness->id]);

        $response = $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.properties.forgiveness.trashed_toggle', [$this->property, $forgiveness]));

        $response->assertRedirect();
        $this->assertDatabaseHas('property_tax_forgiveness', ['id' => $forgiveness->id, 'deleted_at' => null]);
    }
}
