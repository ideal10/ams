<?php

namespace Database\Factories\Site\Models;

use App\Site\Models\PrivacyPolicyVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Rows are written as they are stored, without `publish()`/`withdraw()`, so
 * no `published`/`withdrawn` activity is logged. Use the model methods to
 * test those.
 *
 * @extends Factory<PrivacyPolicyVersion>
 */
class PrivacyPolicyVersionFactory extends Factory
{
    protected $model = PrivacyPolicyVersion::class;

    /**
     * The draft being edited (no number, not published).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content' => "# Política de tratamiento de datos\n\nVigente desde el ".PrivacyPolicyVersion::DATE_PLACEHOLDER.".\n\n## 1. Objetivo\n\n".fake()->paragraph(),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes): array => [
            'number' => null,
            'published_at' => null,
        ]);
    }

    /**
     * The next published version, in force unless a later one exists.
     */
    public function published(): static
    {
        return $this->state(fn (array $attributes): array => [
            'number' => (int) PrivacyPolicyVersion::published()->max('number') + 1,
            'published_at' => now(),
            'published_by_name' => fake()->name(),
            'declaration' => PrivacyPolicyVersion::DECLARATION,
            'confirmed_email' => fake()->safeEmail(),
            'published_ip' => fake()->ipv4(),
        ]);
    }

    /**
     * A published version that was withdrawn.
     */
    public function withdrawn(): static
    {
        return $this->published()->state(fn (array $attributes): array => [
            'withdrawn_at' => now(),
            'withdrawn_by_name' => fake()->name(),
            'withdrawal_reason' => 'Se publicó con un error',
            'withdrawal_declaration' => PrivacyPolicyVersion::WITHDRAWAL_DECLARATION,
            'withdrawal_confirmed_email' => fake()->safeEmail(),
            'withdrawn_ip' => fake()->ipv4(),
        ]);
    }
}
