<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

class PersuasiveInvoiceGenerationRegenerateTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_regenerate_clears_prior_output_and_redispatches_the_job(): void
    {
        Queue::fake();
        Storage::fake('local');

        $user = PrivateUserFactory::new()->create();
        $folder = 'private/persuasive-invoices/test-generation';
        Storage::disk('local')->put($folder.'/bundle.pdf', 'pdf-contents');

        $generation = PersuasiveInvoiceGeneration::create([
            'state' => 'completed',
            'folder' => $folder,
            'total_count' => 1,
            'processed_count' => 1,
            'log_entries' => [['type' => 'success', 'cadastral_code' => '123', 'message' => 'ok', 'timestamp' => now()->toIso8601String()]],
        ]);

        $invoice = PersuasiveInvoice::create([
            'persuasive_invoice_generation_id' => $generation->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now(),
        ]);

        $response = $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.regenerate', $generation));

        $response->assertRedirect(route('private.treasury.persuasive_invoice_generations.show', $generation));

        $generation->refresh();
        $this->assertEquals('pending', $generation->state);
        $this->assertNull($generation->folder);
        $this->assertEquals(0, $generation->total_count);
        $this->assertEquals(0, $generation->processed_count);
        $this->assertEquals([], $generation->log_entries);

        $this->assertDatabaseMissing('property_tax_persuasive_invoices', ['id' => $invoice->id]);
        Storage::disk('local')->assertDirectoryEmpty($folder);
        Queue::assertPushed(GenerateMassPersuasiveInvoices::class);
    }

    public function test_regenerate_refuses_when_pending_or_processing(): void
    {
        Queue::fake();

        $user = PrivateUserFactory::new()->create();
        $generation = PersuasiveInvoiceGeneration::create(['state' => 'processing']);

        $response = $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.regenerate', $generation));

        $response->assertSessionHasErrors(['regenerate']);
        $generation->refresh();
        $this->assertEquals('processing', $generation->state);
        Queue::assertNotPushed(GenerateMassPersuasiveInvoices::class);
    }

    public function test_regenerate_works_for_a_failed_generation_without_a_folder(): void
    {
        Queue::fake();

        $user = PrivateUserFactory::new()->create();
        $generation = PersuasiveInvoiceGeneration::create(['state' => 'failed', 'exception' => 'boom']);

        $response = $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.regenerate', $generation));

        $response->assertRedirect(route('private.treasury.persuasive_invoice_generations.show', $generation));

        $generation->refresh();
        $this->assertEquals('pending', $generation->state);
        $this->assertNull($generation->exception);
        Queue::assertPushed(GenerateMassPersuasiveInvoices::class);
    }

    public function test_regenerate_works_for_a_generation_completed_with_errors(): void
    {
        Queue::fake();

        $user = PrivateUserFactory::new()->create();
        $generation = PersuasiveInvoiceGeneration::create(['state' => 'completed_with_errors']);

        $response = $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.regenerate', $generation));

        $response->assertRedirect(route('private.treasury.persuasive_invoice_generations.show', $generation));

        $this->assertEquals('pending', $generation->refresh()->state);
        Queue::assertPushed(GenerateMassPersuasiveInvoices::class);
    }
}
