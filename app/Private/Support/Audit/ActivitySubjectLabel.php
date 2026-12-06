<?php

namespace App\Private\Support\Audit;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;

/**
 * Class names never reach the UI: activity subjects are shown with the
 * Spanish label from `private.audit.subjects`, falling back to the class
 * basename for subjects without one.
 */
class ActivitySubjectLabel
{
    public static function for(?string $type): ?string
    {
        if ($type === null) {
            return null;
        }

        $basename = class_basename(Relation::getMorphedModel($type) ?? $type);
        $key = 'private.audit.subjects.'.Str::snake($basename);
        $label = __($key);

        return $label === $key ? $basename : $label;
    }
}
