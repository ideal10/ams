<?php

namespace App\Enums;

/**
 * Office modules an entity can switch on or off. Each one is a Pennant
 * feature scoped to the entity, active unless Admin turns it off.
 * Administration (roles, users, audit) is always available.
 */
enum OfficeModule: string
{
    case Treasury = 'treasury';
    case HumanResources = 'human_resources';
    case DocumentManagement = 'document_management';

    public function featureName(): string
    {
        return 'office-module.'.$this->value;
    }

    public function label(): string
    {
        return __('office.authorization.modules.'.$this->value);
    }
}
