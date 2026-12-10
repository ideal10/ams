<?php

namespace App\Admin\Services\PropertyHealth;

/**
 * How much a finding matters. Nothing is ever corrected automatically: the
 * severity only tells the reviewer where to look first.
 */
enum Severity: string
{
    /** Breaks something the application does today (a page, a lookup, a constraint). */
    case Blocking = 'blocking';

    /** Tolerated by the code but surprising or inconsistent; worth a look. */
    case Warning = 'warning';

    /** Informational: often legitimate legacy data, shown so it is not a surprise. */
    case Info = 'info';
}
