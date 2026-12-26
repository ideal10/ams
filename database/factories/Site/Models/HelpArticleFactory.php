<?php

namespace Database\Factories\Site\Models;

use App\Site\Models\HelpArticle;
use App\Site\Models\HelpModule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HelpArticle>
 */
class HelpArticleFactory extends Factory
{
    protected $model = HelpArticle::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'help_module_id' => HelpModule::factory(),
            'title' => 'Cómo '.fake()->unique()->words(3, true),
            'content' => fake()->paragraph(),
            'published' => true,
        ];
    }
}
