<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Context;

/**
 * Tags every activity logged by an `AuditsChanges` model inside a callback
 * with extra properties, so a multi-model operation (e.g. applying a property
 * mutation) can be traced as one unit in the activity log.
 */
class AuditContext
{
    private const KEY = 'audit_properties';

    /**
     * @template T
     *
     * @param  array<string, mixed>  $properties
     * @param  callable(): T  $callback
     * @return T
     */
    public static function scope(array $properties, callable $callback): mixed
    {
        return Context::scope($callback, hidden: [self::KEY => [...self::properties(), ...$properties]]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function properties(): array
    {
        return Context::getHidden(self::KEY, []);
    }
}
