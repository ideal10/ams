<?php

namespace Database\Factories\Private\Models\Treasury\PropertyMutation;

use App\Private\Enums\Treasury\PropertyMutationIssueSeverity;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationIssue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyMutationIssue>
 */
class PropertyMutationIssueFactory extends Factory
{
    protected $model = PropertyMutationIssue::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mutation_id' => PropertyMutationFactory::new(),
            'severity' => PropertyMutationIssueSeverity::WARNING,
            'code' => 'main_owner_changes',
            'message' => 'Cambia el propietario principal.',
        ];
    }
}
