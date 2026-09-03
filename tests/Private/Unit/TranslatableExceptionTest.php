<?php

namespace Tests\Private\Unit;

use App\Exceptions\TranslatableException;
use App\Private\Enums\Treasury\PropertyTax\ConceptCapType;
use App\Private\Enums\Treasury\PropertyTax\RateSettingType;
use Tests\TestCase;

class TranslatableExceptionTest extends TestCase
{
    public function test_message_is_resolved_via_translation_key(): void
    {
        $exception = new TranslatableException(
            'exceptions.private.treasury.no_applicable_interest_rate',
            ['year' => 2026, 'month' => 3],
        );

        $this->assertSame(
            'No se encontró una tasa de interés aplicable para el mes 3 del año 2026.',
            $exception->getMessage(),
        );
        $this->assertSame('exceptions.private.treasury.no_applicable_interest_rate', $exception->translationKey());
    }

    public function test_message_resolves_params(): void
    {
        $exception = new TranslatableException(
            'exceptions.private.treasury.zero_concept_divisor',
            ['type' => 'property'],
        );

        $this->assertSame(
            "La tarifa de tipo 'property' tiene un divisor igual a cero.",
            $exception->getMessage(),
        );
        $this->assertSame(['type' => 'property'], $exception->params());
    }

    public function test_rate_setting_type_label_resolves_via_translation(): void
    {
        $this->assertSame('Predial', RateSettingType::PROPERTY->label());
        $this->assertSame('Bomberil', RateSettingType::FIRE_DEPARTMENT->label());
    }

    public function test_rate_cap_type_label_resolves_via_translation(): void
    {
        $this->assertSame('Tope de % sobre el monto anterior', ConceptCapType::PREV_AMOUNT_PERCENTAGE->label());
        $this->assertSame('Tope Ley 44 de 1990', ConceptCapType::LAW44_OF_1990->label());
    }
}
