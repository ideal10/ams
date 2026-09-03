<?php

namespace Tests\Private\Feature;

use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

class PersuasiveInvoiceGenerationDestroyTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_destroy_deletes_the_record_and_its_folder(): void
    {
        Storage::fake('local');

        $user = PrivateUserFactory::new()->create();
        $folder = 'private/persuasive-invoices/test-generation';
        Storage::disk('local')->put($folder.'/bundle.pdf', 'pdf-contents');

        $generation = PersuasiveInvoiceGeneration::create([
            'state' => 'completed',
            'folder' => $folder,
        ]);

        $response = $this->actingAs($user, 'private')
            ->delete(route('private.treasury.persuasive_invoice_generations.destroy', $generation));

        $response->assertRedirect(route('private.treasury.persuasive_invoice_generations.index'));
        $this->assertDatabaseMissing('property_tax_persuasive_invoice_generations', ['id' => $generation->id]);
        Storage::disk('local')->assertDirectoryEmpty($folder);
    }

    public function test_destroy_refuses_to_delete_a_processing_generation(): void
    {
        Storage::fake('local');

        $user = PrivateUserFactory::new()->create();
        $generation = PersuasiveInvoiceGeneration::create(['state' => 'processing']);

        $response = $this->actingAs($user, 'private')
            ->delete(route('private.treasury.persuasive_invoice_generations.destroy', $generation));

        $response->assertSessionHasErrors(['delete']);
        $this->assertDatabaseHas('property_tax_persuasive_invoice_generations', ['id' => $generation->id]);
    }

    public function test_destroy_deletes_a_generation_without_a_folder(): void
    {
        $user = PrivateUserFactory::new()->create();
        $generation = PersuasiveInvoiceGeneration::create(['state' => 'failed']);

        $response = $this->actingAs($user, 'private')
            ->delete(route('private.treasury.persuasive_invoice_generations.destroy', $generation));

        $response->assertRedirect(route('private.treasury.persuasive_invoice_generations.index'));
        $this->assertDatabaseMissing('property_tax_persuasive_invoice_generations', ['id' => $generation->id]);
    }
}
