<?php

namespace Tests\Private\Feature\PropertyMutation;

use App\Private\Enums\Treasury\PropertyMutationOperation;
use App\Private\Enums\Treasury\PropertyMutationStatus;
use App\Private\Exceptions\Treasury\PropertyMutationException;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationAnnuller;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationApplier;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationValidator;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Private\Support\Money\MoneyFactory;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;
use Tests\Private\Feature\Concerns\MakesBillableProperty;
use Tests\Private\Feature\PropertyMutation\Concerns\BuildsPropertyMutations;
use Tests\TenantTestCase;

class PropertyMutationAnnullerTest extends TenantTestCase
{
    use BuildsPropertyMutations, MakesBillableProperty, RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-01 10:00:00'));
        Queue::fake();
        $this->user = PrivateUserFactory::new()->create();
    }

    private function apply(PropertyMutation $mutation): PropertyMutation
    {
        app(PropertyMutationValidator::class)->validateAndStore($mutation);

        return app(PropertyMutationApplier::class)->apply($mutation->refresh(), $this->user, true);
    }

    private function assertAnnulBlocked(PropertyMutation $mutation, string $reasonFragment): void
    {
        try {
            app(PropertyMutationAnnuller::class)->annul($mutation, $this->user);
            $this->fail('Expected the annulment to be refused.');
        } catch (PropertyMutationException $e) {
            $this->assertSame('exceptions.private.treasury.property_mutation.annul_blocked', $e->translationKey());
            $this->assertStringContainsString($reasonFragment, $e->getMessage());
        }

        $this->assertSame(PropertyMutationStatus::APPLIED, $mutation->refresh()->status);
    }

    public function test_annulling_restores_the_previous_data(): void
    {
        $this->actingAs($this->user, 'private');
        $property = $this->makeBillablePropertyForYears([self::YEAR]);
        $property->cadastral_code = self::CODE;
        $property->save();
        $oldRecord = $property->records()->first();
        $oldOwner = $property->owners()->first();
        $invoice = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
        );

        $applied = $this->apply($this->makeDraft([
            ...$this->replacement(['appraisal_value' => '50000.00']),
            ['operation' => PropertyMutationOperation::INSCRIBE, 'cadastral_code' => '0100000000010001000000999'],
        ]));

        Carbon::setTestNow(now()->addHour());
        $annulled = app(PropertyMutationAnnuller::class)->annul($applied, $this->user);

        $this->assertSame(PropertyMutationStatus::ANNULLED, $annulled->status);
        $this->assertSame($this->user->id, $annulled->annulled_by);
        $this->assertSame([$oldRecord->id], $property->records()->pluck('id')->all());
        $this->assertSame([$oldOwner->id], $property->owners()->pluck('id')->all());
        $this->assertSame('10000.00', MoneyFactory::toDecimalString($property->records()->first()->appraisal_value));
        $this->assertSame([$oldRecord->id], $invoice->assessments()->pluck('record_id')->unique()->values()->all());
        $this->assertNull(Property::firstWhere('cadastral_code', '0100000000010001000000999'));
        $this->assertTrue(Activity::query()
            ->where('properties->property_mutation_id', $applied->id)
            ->where('event', 'annulled')
            ->exists());
    }

    public function test_cannot_annul_once_the_year_was_paid_afterwards(): void
    {
        $property = $this->makeProperty();
        $applied = $this->apply($this->makeDraft());

        Carbon::setTestNow(now()->addDay());
        $property->records()->first()->update(['paid_at' => now()]);

        $this->assertAnnulBlocked($applied, 'se pagó después');
    }

    public function test_cannot_annul_once_a_later_mutation_replaced_the_data(): void
    {
        $this->makeProperty();
        $first = $this->apply($this->makeDraft());

        Carbon::setTestNow(now()->addDay());
        $this->apply($this->makeDraft($this->replacement(['appraisal_value' => '30000.00'])));

        $this->assertAnnulBlocked($first, 'reemplazado por otra mutación');
    }

    public function test_cannot_annul_once_documents_were_issued_with_the_new_data(): void
    {
        $property = $this->makeBillablePropertyForYears([self::YEAR]);
        $property->cadastral_code = self::CODE;
        $property->save();
        $mainOwner = $property->owners()->first();
        $mainOwner->update(['is_main' => true, 'order' => 1]);

        $applied = $this->apply($this->makeDraft($this->replacement([
            'appraisal_value' => '20000.00',
            'owners' => [['identification_number' => $mainOwner->identification_number]],
        ])));

        Carbon::setTestNow(now()->addDay());
        app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property->refresh(),
            interest_enabled: false,
        );

        $this->assertAnnulBlocked($applied, 'documentos');
        $this->assertNotEmpty(app(PropertyMutationAnnuller::class)->blockers($applied));
    }

    public function test_only_applied_mutations_can_be_annulled(): void
    {
        $draft = $this->makeDraft();

        $this->expectException(PropertyMutationException::class);
        $this->expectExceptionMessage('Solo se pueden anular mutaciones aplicadas.');

        app(PropertyMutationAnnuller::class)->annul($draft, $this->user);
    }
}
