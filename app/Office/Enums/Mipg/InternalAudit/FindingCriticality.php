<?php

namespace App\Office\Enums\Mipg\InternalAudit;

/**
 * How critical a finding is, in the scale the guide of Función Pública fixes
 * (v5, 5.2.4). It leaves the method to the entity: here, probability by
 * impact, one level more when the risk already happened.
 */
enum FindingCriticality: string
{
    case VeryLow = 'very_low';
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case VeryHigh = 'very_high';

    public static function of(int $probability, int $impact, bool $isMaterialized): self
    {
        $level = match (true) {
            $probability * $impact >= 20 => 4,
            $probability * $impact >= 12 => 3,
            $probability * $impact >= 6 => 2,
            $probability * $impact >= 3 => 1,
            default => 0,
        };

        return self::cases()[min(4, $level + ($isMaterialized ? 1 : 0))];
    }

    public function label(): string
    {
        return match ($this) {
            self::VeryLow => 'Muy baja',
            self::Low => 'Baja',
            self::Medium => 'Media',
            self::High => 'Alta',
            self::VeryHigh => 'Muy alta',
        };
    }
}
