<?php

namespace Database\Factories\Private\Models\Treasury\PropertyMutation;

use App\Private\Enums\Treasury\PropertyMutationEffectAction;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationEffect;
use App\Private\Models\Treasury\PropertyRecord;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyRecordFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyMutationEffect>
 */
class PropertyMutationEffectFactory extends Factory
{
    protected $model = PropertyMutationEffect::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'line_id' => PropertyMutationLineFactory::new(),
            'action' => PropertyMutationEffectAction::INSCRIBED,
            'subject_type' => (new PropertyRecord)->getMorphClass(),
            'subject_id' => PropertyRecordFactory::new()->state(['property_id' => PropertyFactory::new()]),
        ];
    }
}
