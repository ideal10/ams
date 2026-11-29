<?php

namespace Database\Factories\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyTax\DocumentSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentSetting>
 */
class DocumentSettingFactory extends Factory
{
    protected $model = DocumentSetting::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'treasurer_name' => $this->faker->name(),
            'treasurer_title' => 'Tesorero Municipal',
            'clearance_signer_name' => $this->faker->name(),
            'clearance_signer_title' => 'Secretario de Hacienda',
            'property_tax_article' => 'Acuerdo '.$this->faker->numberBetween(1, 30).' de 2016',
            'notification_article' => 'artículos 720 y 722 del Estatuto Tributario',
            'barcode_prefix' => '415',
            'barcode_code' => (string) $this->faker->numerify('#############'),
        ];
    }

    /**
     * No barcode configured.
     */
    public function withoutBarcode(): static
    {
        return $this->state(fn () => ['barcode_prefix' => null, 'barcode_code' => null]);
    }
}
