<?php

namespace Database\Factories\Site\Models;

use App\Site\Models\InterestLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InterestLink>
 */
class InterestLinkFactory extends Factory
{
    protected $model = InterestLink::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'url' => fake()->url(),
            'active' => true,
        ];
    }

    /** An uploaded file on the public disk instead of an external URL. */
    public function file(string $path = 'interest-links/matriz.xlsx', string $originalName = 'matriz.xlsx'): static
    {
        return $this->state(fn (): array => [
            'url' => null,
            'file' => $path,
            'original_name' => $originalName,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['active' => false]);
    }
}
