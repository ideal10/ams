<?php

namespace App\Private\Enums\Treasury\ICATax;

use App\Traits\HasEnumMaps;

enum ConceptType: string
{
    use HasEnumMaps;

    protected const LABEL_PREFIX = 'private.treasury.ica_tax_concept_type';

    case COMMERCIAL = 'commercial';
    case INDUSTRIAL = 'industrial';
    case SERVICES = 'services';
    case BILLBOARD = 'billboard';
    case FIRE_DEPARTMENT = 'fire_department';

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::COMMERCIAL->value => self::LABEL_PREFIX.'.commercial',
                self::INDUSTRIAL->value => self::LABEL_PREFIX.'.industrial',
                self::SERVICES->value => self::LABEL_PREFIX.'.services',
                self::BILLBOARD->value => self::LABEL_PREFIX.'.billboard',
                self::FIRE_DEPARTMENT->value => self::LABEL_PREFIX.'.fire_department',
            ],
        ];
    }

    public function label(): string
    {
        return __($this->map('labels'));
    }
}
