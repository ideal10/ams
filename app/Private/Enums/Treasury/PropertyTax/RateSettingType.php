<?php

namespace App\Private\Enums\Treasury\PropertyTax;

use App\Traits\HasEnumMaps;

enum RateSettingType: string
{
    use HasEnumMaps;

    protected const LABEL_PREFIX = 'private.treasury.property_tax_rate_setting_type';

    case PROPERTY = 'property';
    case FIRE_DEPARTMENT = 'fire_department';
    case ENVIRONMENTAL = 'environmental';
    case STREET_LIGHTING = 'street_lighting';

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::PROPERTY->value => self::LABEL_PREFIX.'.property',
                self::FIRE_DEPARTMENT->value => self::LABEL_PREFIX.'.fire_department',
                self::ENVIRONMENTAL->value => self::LABEL_PREFIX.'.environmental',
                self::STREET_LIGHTING->value => self::LABEL_PREFIX.'.street_lighting',
            ],
        ];
    }

    public function label(): string
    {
        return __($this->map('labels'));
    }
}
