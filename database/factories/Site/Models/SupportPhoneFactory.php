<?php

namespace Database\Factories\Site\Models;

use App\Site\Models\SupportPhone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportPhone>
 */
class SupportPhoneFactory extends Factory
{
    protected $model = SupportPhone::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => '3'.fake()->numerify('#########'),
            'type' => 'whatsapp',
            'active' => true,
        ];
    }

    /** A landline: dialled directly, never opened in WhatsApp. */
    public function dial(): static
    {
        return $this->state(fn (): array => [
            'number' => '60'.fake()->numerify('########'),
            'type' => 'dial',
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['active' => false]);
    }
}
