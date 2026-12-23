<?php

namespace App\Office\Enums\Mipg\InternalAudit;

/**
 * How critical a unit is by its weighted rating, and every how many years it
 * should be audited (Guía de auditoría interna basada en riesgos, v5).
 */
enum Criticality: string
{
    case Extreme = 'extreme';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';
    case VeryLow = 'very_low';

    public static function of(float $rating): self
    {
        return match (true) {
            $rating >= 4 => self::Extreme,
            $rating >= 3 => self::High,
            $rating >= 2 => self::Medium,
            $rating >= 1 => self::Low,
            default => self::VeryLow,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Extreme => 'Extrema',
            self::High => 'Alta',
            self::Medium => 'Media',
            self::Low => 'Baja',
            self::VeryLow => 'Muy baja',
        };
    }

    public function years(): int
    {
        return match ($this) {
            self::Extreme => 1,
            self::High => 2,
            self::Medium => 3,
            self::Low => 4,
            self::VeryLow => 5,
        };
    }
}
