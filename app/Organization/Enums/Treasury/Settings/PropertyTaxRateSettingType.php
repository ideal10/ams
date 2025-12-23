<?php

namespace App\Organization\Enums\Treasury\Settings;

use App\Traits\HasEnumMaps;

enum PropertyTaxRateSettingType: string
{
    use HasEnumMaps;

    protected const LABEL_PREFIX = 'org.treasury.property_tax_rate_setting_type';

    case PROPERTY = 'property';
    case FIRE_DEPARTMENT = 'fire_department';
    case ENVIRONMENTAL = 'environmental';
    case STREET_LIGHTING = 'street_lighting';

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::PROPERTY => self::LABEL_PREFIX.'.property',
                self::FIRE_DEPARTMENT => self::LABEL_PREFIX.'.fire_department',
                self::ENVIRONMENTAL => self::LABEL_PREFIX.'.environmental',
                self::STREET_LIGHTING => self::LABEL_PREFIX.'.street_lighting',
            ],
        ];
    }
}
