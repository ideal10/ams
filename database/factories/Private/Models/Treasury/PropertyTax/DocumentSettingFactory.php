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
            'treasurer_title_article' => 'El',
            'issuer_uses_treasurer_title' => false,
            'clearance_signer_name' => $this->faker->name(),
            'clearance_signer_title' => 'Secretario de Hacienda',
            'legal_basis_text' => 'Acuerdo '.$this->faker->numberBetween(1, 30).' de 2016',
            'appeal_text' => 'los artículos 720 y siguientes del Estatuto Tributario',
            'notification_text' => 'artículo 565 del Estatuto Tributario',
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
