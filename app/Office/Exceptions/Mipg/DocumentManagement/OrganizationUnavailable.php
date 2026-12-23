<?php

namespace App\Office\Exceptions\Mipg\DocumentManagement;

use App\Exceptions\TranslatableException;
use Throwable;

/**
 * Financiero did not say who works where. Whoever needs it must refuse, never
 * go on as if nobody worked anywhere.
 */
class OrganizationUnavailable extends TranslatableException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('exceptions.office.document_management.organization_unavailable', previous: $previous);
    }
}
