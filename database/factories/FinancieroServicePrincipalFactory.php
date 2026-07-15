<?php

namespace Database\Factories;

use App\Models\FinancieroServicePrincipal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinancieroServicePrincipal>
 */
class FinancieroServicePrincipalFactory extends Factory
{
    protected $model = FinancieroServicePrincipal::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'name' => $this->faker->company(),
        ];
    }
}
