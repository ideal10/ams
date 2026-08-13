<?php

namespace App\Private\Enums\Treasury\ICATax;

use App\Traits\HasEnumMaps;

enum RateSettingType: string
{
    use HasEnumMaps;

    protected const LABEL_PREFIX = 'private.treasury.ica_tax_rate_setting_type';

    case COMMERCIAL = 'commercial';
    case INDUSTRIAL = 'industrial';
    case SERVICES = 'services';

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::COMMERCIAL->value => self::LABEL_PREFIX.'.commercial',
                self::INDUSTRIAL->value => self::LABEL_PREFIX.'.industrial',
                self::SERVICES->value => self::LABEL_PREFIX.'.services',
            ],
        ];
    }

    public function label(): string
    {
        return __($this->map('labels'));
    }
}
