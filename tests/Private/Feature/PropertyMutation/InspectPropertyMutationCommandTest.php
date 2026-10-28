<?php

namespace Tests\Private\Feature\PropertyMutation;

use App\Private\Services\Treasury\PropertyMutation\PropertyMutationApplier;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationValidator;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Private\Feature\PropertyMutation\Concerns\BuildsPropertyMutations;
use Tests\TenantTestCase;

class InspectPropertyMutationCommandTest extends TenantTestCase
{
    use BuildsPropertyMutations, RefreshDatabase;

    public function test_prints_lines_issues_effects_and_annul_state_without_writing(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 10:00:00'));
        $this->makeProperty();
        $mutation = $this->makeDraft($this->replacement(['appraisal_value' => '12000.00']));
        app(PropertyMutationValidator::class)->validateAndStore($mutation);
        app(PropertyMutationApplier::class)->apply($mutation->refresh(), PrivateUserFactory::new()->create(), true);
        $updatedAt = $mutation->refresh()->updated_at;

        $this->artisan('treasury:inspect-property-mutation', ['consecutive' => $mutation->consecutive, '--tenant' => $this->tenant->id])
            ->expectsOutputToContain($mutation->id)
            ->expectsOutputToContain('12000.00')
            ->expectsOutputToContain('Effects ledger')
            ->expectsOutputToContain('Can be annulled.')
            ->assertExitCode(0);

        tenancy()->initialize($this->tenant);
        $this->assertEquals($updatedAt, $mutation->refresh()->updated_at);
    }

    public function test_fails_for_unknown_mutations_or_tenants(): void
    {
        $this->artisan('treasury:inspect-property-mutation', ['consecutive' => 99, '--tenant' => $this->tenant->id])
            ->assertExitCode(1);
        $this->artisan('treasury:inspect-property-mutation', ['consecutive' => 1, '--tenant' => 'missing'])
            ->assertExitCode(1);
    }
}
