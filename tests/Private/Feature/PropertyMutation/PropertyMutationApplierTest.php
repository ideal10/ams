<?php

namespace Tests\Private\Feature\PropertyMutation;

use App\Private\Enums\Treasury\PropertyMutationEffectAction;
use App\Private\Enums\Treasury\PropertyMutationOperation;
use App\Private\Enums\Treasury\PropertyMutationStatus;
use App\Private\Exceptions\Treasury\PropertyMutationException;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLine;
use App\Private\Models\Treasury\PropertyOwner;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Services\Treasury\PaymentReconciliationService;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationApplier;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationValidator;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Private\Support\Money\MoneyFactory;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyOwnerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Tests\Private\Feature\Concerns\MakesBillableProperty;
use Tests\Private\Feature\PropertyMutation\Concerns\BuildsPropertyMutations;
use Tests\TenantTestCase;

class PropertyMutationApplierTest extends TenantTestCase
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

    private function validateAndApply(PropertyMutation $mutation, bool $acknowledge = true): PropertyMutation
    {
        app(PropertyMutationValidator::class)->validateAndStore($mutation);

        return app(PropertyMutationApplier::class)->apply($mutation->refresh(), $this->user, $acknowledge);
    }

    private function assertRefused(string $key, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected PropertyMutationException [{$key}].");
        } catch (PropertyMutationException $e) {
            $this->assertSame('exceptions.private.treasury.property_mutation.'.$key, $e->translationKey());
        }
    }

    public function test_a_cancel_and_inscribe_pair_replaces_the_years_record_and_owners_only(): void
    {
        $property = $this->makeProperty();
        $oldRecord = $property->records()->first();
        $oldOwner = $property->owners()->first();
        $otherYearOwner = PropertyOwnerFactory::new()->create([
            'property_id' => $property->id,
            'fiscal_year' => 2025,
            'identification_number' => self::MAIN_DOCUMENT,
        ]);

        $applied = $this->validateAndApply($this->makeDraft($this->replacement([
            'appraisal_value' => '25000.00',
            'address' => 'CARRERA 9 # 8-7',
            'owners' => [['name' => 'ANA GOMEZ'], ['name' => 'LUIS ROJAS', 'identification_number' => '3000000003']],
        ])));

        $this->assertSame(PropertyMutationStatus::APPLIED, $applied->status);
        $this->assertSame($this->user->id, $applied->applied_by);
        $this->assertSoftDeleted($oldRecord);
        $this->assertSoftDeleted($oldOwner);
        $this->assertNotSoftDeleted($otherYearOwner);

        $newRecord = $property->records()->inYear(self::YEAR)->sole();
        $this->assertSame('25000.00', MoneyFactory::toDecimalString($newRecord->appraisal_value));
        $this->assertSame('CARRERA 9 # 8-7', $newRecord->address);

        $owners = $property->owners()->inYear(self::YEAR)->orderBy('order')->get();
        $this->assertSame(['ANA GOMEZ', 'LUIS ROJAS'], $owners->pluck('name')->all());
        $this->assertSame([true, false], $owners->pluck('is_main')->all());
        $this->assertSame(2, (int) $owners[0]->total);

        [$cancelLine, $inscribeLine] = $applied->lines()->get()->all();
        $this->assertSame([$property->id, $property->id], [$cancelLine->property_id, $inscribeLine->property_id]);
        $this->assertSame(['cancelled', 'cancelled'], $cancelLine->effects->pluck('action')->map->value->all());
        $this->assertSame(['inscribed', 'inscribed', 'inscribed'], $inscribeLine->effects->pluck('action')->map->value->all());
    }

    public function test_carries_status_and_moves_assessments_so_later_payments_settle_the_new_record(): void
    {
        $property = $this->makeBillablePropertyForYears([self::YEAR]);
        $property->cadastral_code = self::CODE;
        $property->save();
        $mainOwner = $property->owners()->first();
        $mainOwner->update(['is_main' => true, 'order' => 1]);
        $oldRecord = $property->records()->first();
        $oldRecord->update(['rate_per_mille' => 8, 'stratum' => 2, 'economic_destination_code' => 'A', 'property_type_id' => null, 'economic_destination_id' => null]);

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
        );

        $this->validateAndApply($this->makeDraft($this->replacement([
            'appraisal_value' => '12000.00',
            'owners' => [['identification_number' => $mainOwner->identification_number]],
        ])));

        $newRecord = $property->records()->inYear(self::YEAR)->sole();
        $this->assertEquals(8, $newRecord->rate_per_mille);
        $this->assertSame([$newRecord->id], $invoice->assessments()->pluck('record_id')->unique()->values()->all());

        // Regression: before re-pointing, this marked the soft-deleted record paid and left the new one outstanding.
        app(PaymentReconciliationService::class)->markPaid($invoice->refresh());

        $this->assertNotNull($newRecord->refresh()->paid_at);
        $this->assertSame([], $property->records()->outstanding()->pluck('id')->all());
    }

    public function test_carries_paid_and_settled_status_to_the_new_record_whatever_the_line_order(): void
    {
        $this->makeProperty(['paid_at' => '2026-01-15 00:00:00', 'settled_at' => '2026-01-20 00:00:00']);

        // The Inscribe line comes first: cancellations are still applied before it.
        $this->validateAndApply($this->makeDraft(array_reverse($this->replacement(['appraisal_value' => '15000.00']))));

        $newRecord = Property::firstWhere('cadastral_code', self::CODE)->records()->sole();
        $this->assertSame('2026-01-15', $newRecord->paid_at->toDateString());
        $this->assertSame('2026-01-20', $newRecord->settled_at->toDateString());
    }

    public function test_inscribes_new_properties_and_cancels_years(): void
    {
        $property = $this->makeProperty();

        $applied = $this->validateAndApply($this->makeDraft([
            ['operation' => PropertyMutationOperation::CANCEL],
            ['operation' => PropertyMutationOperation::INSCRIBE, 'cadastral_code' => '0100000000010001000000999'],
        ]));

        $this->assertSame(0, $property->records()->count());
        $this->assertSame(0, $property->owners()->count());

        $created = Property::firstWhere('cadastral_code', '0100000000010001000000999');
        $this->assertSame(1, $created->records()->count());
        $this->assertContains(
            PropertyMutationEffectAction::PROPERTY_CREATED,
            $applied->effects()->get()->pluck('action')->all(),
        );
    }

    public function test_refuses_unless_validated_without_errors_and_with_warnings_acknowledged(): void
    {
        $this->makeProperty(['paid_at' => '2026-01-15']);
        $applier = app(PropertyMutationApplier::class);

        $draft = $this->makeDraft();
        $this->assertRefused('not_validated', fn () => $applier->apply($draft, $this->user, true));

        $this->assertRefused('warnings_not_acknowledged', fn () => $this->validateAndApply($draft, acknowledge: false));

        $broken = $this->makeDraft([['operation' => PropertyMutationOperation::CANCEL, 'cadastral_code' => 'X']]);
        $this->assertRefused('has_errors', fn () => $this->validateAndApply($broken));

        $this->assertSame(PropertyMutationStatus::DRAFT, $draft->refresh()->status);
        $this->assertSame(1, PropertyRecord::count());
    }

    public function test_refuses_when_the_data_changed_since_validation(): void
    {
        $property = $this->makeProperty();
        $draft = $this->makeDraft();
        app(PropertyMutationValidator::class)->validateAndStore($draft);

        Carbon::setTestNow(now()->addMinute());
        $property->records()->first()->update(['address' => 'CAMBIO CONCURRENTE']);

        $this->assertRefused('record_changed', fn () => app(PropertyMutationApplier::class)->apply($draft->refresh(), $this->user, true));

        $property->records()->first()->update(['paid_at' => now()]);
        app(PropertyMutationValidator::class)->validateAndStore($draft);
        $property->records()->first()->update(['paid_at' => null]);

        $this->assertRefused('issues_changed', fn () => app(PropertyMutationApplier::class)->apply($draft->refresh(), $this->user, true));
    }

    public function test_refuses_to_apply_twice(): void
    {
        $this->makeProperty();
        $applied = $this->validateAndApply($this->makeDraft());

        $this->assertRefused('not_draft', fn () => app(PropertyMutationApplier::class)->apply($applied, $this->user, true));
    }

    public function test_a_failing_line_rolls_back_every_line_and_logs_where_it_failed(): void
    {
        $this->makeProperty();
        $this->makeProperty(code: '0100000000010001000000002');
        $draft = $this->makeDraft([...$this->replacement(), ...$this->replacement(['cadastral_code' => '0100000000010001000000002'])]);
        app(PropertyMutationValidator::class)->validateAndStore($draft);
        $failingLine = $draft->lines[3];
        Log::spy();

        $applier = new class(app(PropertyMutationValidator::class)) extends PropertyMutationApplier
        {
            protected function inscribeLine(PropertyMutationLine $line, Collection $cancelledRecords): int
            {
                if ($line->position === 4) {
                    throw new RuntimeException('boom');
                }

                return parent::inscribeLine($line, $cancelledRecords);
            }
        };

        try {
            $applier->apply($draft->refresh(), $this->user, true);
            $this->fail('Expected the failure to propagate.');
        } catch (RuntimeException) {
        }

        $this->assertSame(2, PropertyRecord::count());
        $this->assertSame(0, PropertyRecord::onlyTrashed()->count());
        $this->assertSame(PropertyMutationStatus::DRAFT, $draft->refresh()->status);
        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context): bool => $context['property_mutation_line_id'] === $failingLine->id,
        );
    }

    public function test_every_change_is_audited_with_the_user_and_mutation(): void
    {
        $this->actingAs($this->user, 'private');
        $this->makeProperty();

        $applied = $this->validateAndApply($this->makeDraft($this->replacement(['appraisal_value' => '11000.00'])));

        $activities = Activity::query()->where('properties->property_mutation_id', $applied->id)->get();
        $subjects = $activities->pluck('subject_type')->unique()->values()->all();

        $this->assertContains((new PropertyRecord)->getMorphClass(), $subjects);
        $this->assertContains((new PropertyOwner)->getMorphClass(), $subjects);
        $this->assertContains('applied', $activities->where('subject_type', $applied->getMorphClass())->pluck('event')->all());
        $this->assertTrue($activities->every(fn (Activity $activity): bool => $activity->causer_id === $this->user->id));
    }
}
