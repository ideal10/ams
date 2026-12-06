<?php

namespace App\Office\Enums\Treasury;

/**
 * Errors block applying a property mutation; warnings must be acknowledged.
 */
enum PropertyMutationIssueSeverity: string
{
    case ERROR = 'error';
    case WARNING = 'warning';
}
