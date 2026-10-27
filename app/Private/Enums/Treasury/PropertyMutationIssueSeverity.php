<?php

namespace App\Private\Enums\Treasury;

/**
 * Errors block applying a property mutation; warnings must be acknowledged.
 */
enum PropertyMutationIssueSeverity: string
{
    case ERROR = 'error';
    case WARNING = 'warning';
}
