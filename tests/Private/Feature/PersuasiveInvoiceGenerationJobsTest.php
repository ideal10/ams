<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TenantTestCase;

class PersuasiveInvoiceGenerationJobsTest extends TenantTestCase
{
    use RefreshDatabase;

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
}
