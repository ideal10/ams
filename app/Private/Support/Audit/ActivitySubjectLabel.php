<?php

namespace App\Private\Support\Audit;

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

        $key = 'private.audit.subjects.'.Str::snake(class_basename($type));
        $label = __($key);

        return $label === $key ? class_basename($type) : $label;
    }
}
