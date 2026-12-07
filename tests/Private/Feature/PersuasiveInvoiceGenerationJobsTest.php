<?php

namespace Tests\Private\Feature;

use App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceGenerationMode;
use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoiceDocuments;
use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\DocumentSettingFactory;
use Illuminate\Support\Facades\Queue;
use Tests\TenantTestCase;

class PersuasiveInvoiceGenerationJobsTest extends TenantTestCase
{
    public function test_store_dispatches_generation_job(): void
    {
        Queue::fake();
        $user = PrivateUserFactory::new()->create();

        $response = $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.store'), []);

        $response->assertRedirect();
        Queue::assertPushed(GenerateMassPersuasiveInvoices::class);
    }

    public function test_from_consecutive_is_accepted_at_store(): void
    {
        Queue::fake();
        $user = PrivateUserFactory::new()->create();

        $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.store'), [
                'from_consecutive' => 501,
            ]);

        $generation = PersuasiveInvoiceGeneration::latest()->firstOrFail();
        $this->assertEquals(501, $generation->from_consecutive);
    }

    public function test_failed_persists_state_and_exception_message(): void
    {
        $generation = PersuasiveInvoiceGeneration::create([]);

        (new GenerateMassPersuasiveInvoices($generation))->failed(new \RuntimeException('boom'));

        $generation->refresh();
        $this->assertEquals('failed', $generation->state);
        $this->assertEquals('boom', $generation->exception);
    }

    public function test_store_does_not_dispatch_the_documents_job(): void
    {
        Queue::fake();
        $user = PrivateUserFactory::new()->create();

        $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.store'), []);

        Queue::assertNotPushed(GenerateMassPersuasiveInvoiceDocuments::class);
    }

    public function test_generate_documents_dispatches_the_documents_job_for_a_finished_generation(): void
    {
        Queue::fake();
        $user = PrivateUserFactory::new()->create();
        $generation = $this->finishedGenerationWithInvoice();

        $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.generate_documents', $generation))
            ->assertRedirect(route('private.treasury.persuasive_invoice_generations.show', $generation));

        Queue::assertPushed(
            GenerateMassPersuasiveInvoiceDocuments::class,
            fn (GenerateMassPersuasiveInvoiceDocuments $job) => $job->persuasiveInvoiceGeneration->is($generation),
        );
        $this->assertEquals('pending', $generation->refresh()->documents_state);
    }

    public function test_generate_documents_is_refused_while_the_generation_is_still_running(): void
    {
        Queue::fake();
        $user = PrivateUserFactory::new()->create();
        $generation = $this->finishedGenerationWithInvoice(['state' => 'processing']);

        $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.generate_documents', $generation))
            ->assertSessionHasErrors('generate_documents');

        Queue::assertNotPushed(GenerateMassPersuasiveInvoiceDocuments::class);
    }

    public function test_generate_documents_is_refused_while_documents_are_already_running(): void
    {
        Queue::fake();
        $user = PrivateUserFactory::new()->create();
        $generation = $this->finishedGenerationWithInvoice(['documents_state' => 'processing']);

        $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.generate_documents', $generation))
            ->assertSessionHasErrors('generate_documents');

        Queue::assertNotPushed(GenerateMassPersuasiveInvoiceDocuments::class);
    }

    public function test_generate_documents_is_refused_when_the_generation_created_no_invoices(): void
    {
        Queue::fake();
        $user = PrivateUserFactory::new()->create();
        $generation = PersuasiveInvoiceGeneration::create(['state' => 'completed']);

        $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.generate_documents', $generation))
            ->assertSessionHasErrors('generate_documents');

        Queue::assertNotPushed(GenerateMassPersuasiveInvoiceDocuments::class);
    }

    public function test_generate_documents_can_retry_after_a_failed_documents_run(): void
    {
        Queue::fake();
        $user = PrivateUserFactory::new()->create();
        $generation = $this->finishedGenerationWithInvoice([
            'documents_state' => 'failed',
            'documents_exception' => 'boom',
        ]);

        $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.generate_documents', $generation));

        Queue::assertPushed(GenerateMassPersuasiveInvoiceDocuments::class);
        $this->assertNull($generation->refresh()->documents_exception);
    }

    public function test_show_sends_the_invoice_count_the_documents_progress_is_measured_against(): void
    {
        $user = PrivateUserFactory::new()->create();
        // Ten candidate properties, of which only one produced an invoice.
        $generation = $this->finishedGenerationWithInvoice(['total_count' => 10]);

        $this->actingAs($user, 'private')
            ->get(route('private.treasury.persuasive_invoice_generations.show', $generation))
            ->assertInertia(fn ($page) => $page
                ->where('generation.total_count', 10)
                ->where('generation.persuasive_invoices_count', 1));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function finishedGenerationWithInvoice(array $attributes = []): PersuasiveInvoiceGeneration
    {
        $generation = PersuasiveInvoiceGeneration::create(['state' => 'completed', 'total_count' => 1, ...$attributes]);

        PersuasiveInvoice::create([
            'persuasive_invoice_generation_id' => $generation->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now(),
        ]);

        return $generation;
    }

    public function test_mass_generation_is_forbidden_when_the_tenant_only_generates_manually(): void
    {
        Queue::fake();
        DocumentSettingFactory::new()->create(['persuasive_invoice_generation_mode' => PersuasiveInvoiceGenerationMode::MANUAL]);
        $user = PrivateUserFactory::new()->create();
        $generation = $this->finishedGenerationWithInvoice();

        $this->actingAs($user, 'private')->get(route('private.treasury.persuasive_invoice_generations.create'))->assertForbidden();
        $this->actingAs($user, 'private')->post(route('private.treasury.persuasive_invoice_generations.store'), [])->assertForbidden();
        $this->actingAs($user, 'private')->post(route('private.treasury.persuasive_invoice_generations.generate_documents', $generation))->assertForbidden();
        $this->actingAs($user, 'private')->post(route('private.treasury.persuasive_invoice_generations.regenerate', $generation))->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_past_generations_stay_viewable_when_the_tenant_only_generates_manually(): void
    {
        DocumentSettingFactory::new()->create(['persuasive_invoice_generation_mode' => PersuasiveInvoiceGenerationMode::MANUAL]);
        $user = PrivateUserFactory::new()->create();
        $generation = $this->finishedGenerationWithInvoice();

        $this->actingAs($user, 'private')
            ->get(route('private.treasury.persuasive_invoice_generations.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('mass_generation_enabled', false));
        $this->actingAs($user, 'private')
            ->get(route('private.treasury.persuasive_invoice_generations.show', $generation))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('mass_generation_enabled', false));
    }

    public function test_mass_generation_is_allowed_when_the_tenant_uses_both_ways(): void
    {
        Queue::fake();
        DocumentSettingFactory::new()->create(['persuasive_invoice_generation_mode' => PersuasiveInvoiceGenerationMode::BOTH]);

        $this->actingAs(PrivateUserFactory::new()->create(), 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.store'), [])
            ->assertRedirect();

        Queue::assertPushed(GenerateMassPersuasiveInvoices::class);
    }
}
