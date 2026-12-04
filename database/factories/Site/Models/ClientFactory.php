<?php

namespace Database\Factories\Site\Models;

use App\Site\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    protected $model = Client::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'img' => 'clients/'.fake()->unique()->slug(2).'.svg',
            'original_name' => null,
            'extra' => false,
        ];
    }
}
