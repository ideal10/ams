<?php

namespace Tests\Private\Feature\PropertyMutation;

use App\Private\Enums\Treasury\PropertyMutationOperation;
use App\Private\Enums\Treasury\PropertyMutationStatus;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationAnnuller;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationApplier;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationValidator;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Private\Feature\PropertyMutation\Concerns\BuildsPropertyMutations;
use Tests\TenantTestCase;

class SplitCombinedPropertyMutationLinesMigrationTest extends TenantTestCase
{
    use BuildsPropertyMutations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-01 10:00:00'));
    }

    private function migrate(): void
    {
        (require database_path('migrations/tenant/2026_10_28_153802_split_combined_property_mutation_lines.php'))->up();
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function lineShape(PropertyMutation $mutation): array
    {
        return DB::table('property_mutation_lines')
            ->where('mutation_id', $mutation->id)
            ->orderBy('position')
            ->get()
            ->map(fn ($line): array => [$line->operation, (int) $line->position])
            ->all();
    }

    public function test_splits_combined_draft_lines_and_discards_their_validation(): void
    {
        $this->makeProperty();
        $draft = $this->makeDraft([[], ['cadastral_code' => '0100000000010001000000999']]);
        app(PropertyMutationValidator::class)->validateAndStore($draft);
        $combined = $draft->lines[0];
        DB::table('property_mutation_lines')->where('id', $combined->id)->update(['operation' => 'cancel_inscribe']);

        $this->migrate();

        $this->assertSame([['cancel', 1], ['inscribe', 2], ['inscribe', 3]], $this->lineShape($draft));
        $this->assertSame('inscribe', DB::table('property_mutation_lines')->where('id', $combined->id)->value('operation'));
        $this->assertNull($draft->refresh()->validated_at);
        $this->assertSame(0, $draft->issues()->count());
        $this->assertSame([], app(PropertyMutationValidator::class)->validate($draft->refresh())->errors());
    }

    public function test_applied_combined_lines_keep_their_cancelled_rows_and_can_still_be_annulled(): void
    {
        $property = $this->makeProperty();
        $oldRecord = $property->records()->first();
        $user = PrivateUserFactory::new()->create();
        $mutation = $this->makeDraft($this->replacement(['appraisal_value' => '20000.00']));
        app(PropertyMutationValidator::class)->validateAndStore($mutation);
        $applied = app(PropertyMutationApplier::class)->apply($mutation->refresh(), $user, true);

        // Rebuild what a combined line looked like: one line holding both the cancelled and inscribed effects.
        [$cancelLine, $inscribeLine] = $applied->lines()->get()->all();
        DB::table('property_mutation_effects')->where('line_id', $cancelLine->id)->update(['line_id' => $inscribeLine->id]);
        DB::table('property_mutation_lines')->where('id', $cancelLine->id)->delete();
        DB::table('property_mutation_lines')->where('id', $inscribeLine->id)->update(['operation' => 'cancel_inscribe', 'position' => 1]);

        $this->migrate();

        $this->assertSame([['cancel', 1], ['inscribe', 2]], $this->lineShape($applied));
        $lines = $applied->refresh()->lines;
        $this->assertSame(PropertyMutationOperation::CANCEL, $lines[0]->operation);
        $this->assertSame(['cancelled', 'cancelled'], $lines[0]->effects->pluck('action')->map->value->all());
        $this->assertSame(['inscribed', 'inscribed'], $lines[1]->effects->pluck('action')->map->value->all());
        $this->assertSame(PropertyMutationStatus::APPLIED, $applied->status);

        Carbon::setTestNow(now()->addHour());
        app(PropertyMutationAnnuller::class)->annul($applied, $user);

        $this->assertSame([$oldRecord->id], $property->records()->pluck('id')->all());
    }

    public function test_does_nothing_without_combined_lines(): void
    {
        $this->makeProperty();
        $draft = $this->makeDraft();
        app(PropertyMutationValidator::class)->validateAndStore($draft);

        $this->migrate();

        $this->assertSame([['cancel', 1], ['inscribe', 2]], $this->lineShape($draft));
        $this->assertNotNull($draft->refresh()->validated_at);
    }
}
