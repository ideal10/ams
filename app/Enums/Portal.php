<?php

namespace App\Enums;

/**
 * Tenant-served portals an entity can enable. Site and Admin are central and
 * always on, so they are not listed.
 */
enum Portal: string
{
    case Office = 'office';
    case Counter = 'counter';

    /**
     * The `entities` column that switches this portal on.
     */
    public function enabledColumn(): string
    {
        return match ($this) {
            self::Office => 'is_office_enabled',
            self::Counter => 'is_counter_enabled',
        };
    }
}
