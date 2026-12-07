<?php

namespace App\Private\Enums\Treasury\PropertyTax;

use App\Traits\HasEnumMaps;

/**
 * How a tenant issues persuasive invoices: through mass generation runs, one
 * property at a time (a single PDF staff generate by hand), or, rarely, both.
 * Whatever the tenant issues is what the public "Notificaciones jurídicas"
 * page publishes.
 */
enum PersuasiveInvoiceGenerationMode: string
{
    use HasEnumMaps;

    case MASS = 'mass';
    case MANUAL = 'manual';
    case BOTH = 'both';

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::MASS->value => 'Generación masiva',
                self::MANUAL->value => 'Generación manual (PDF individual)',
                self::BOTH->value => 'Ambas',
            ],
        ];
    }

    public function label(): string
    {
        return $this->map('labels');
    }

    public function allowsMass(): bool
    {
        return $this !== self::MANUAL;
    }

    public function allowsManual(): bool
    {
        return $this !== self::MASS;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $mode): array => ['value' => $mode->value, 'label' => $mode->label()],
            self::cases(),
        );
    }
}
