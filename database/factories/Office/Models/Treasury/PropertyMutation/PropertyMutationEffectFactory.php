<?php

namespace Database\Factories\Office\Models\Treasury\PropertyMutation;

use App\Office\Enums\Treasury\PropertyMutationEffectAction;
use App\Office\Models\Treasury\PropertyMutation\PropertyMutationEffect;
use App\Office\Models\Treasury\PropertyRecord;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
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
