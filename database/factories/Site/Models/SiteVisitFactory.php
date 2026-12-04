<?php

namespace Database\Factories\Site\Models;

use App\Site\Models\SiteVisit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SiteVisit>
 */
class SiteVisitFactory extends Factory
{
    protected $model = SiteVisit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => 'view',
            'path' => '/',
            'referrer_host' => null,
            'device' => 'desktop',
            'visitor' => fake()->sha1(),
            'visited_on' => today(),
        ];
    }
}
