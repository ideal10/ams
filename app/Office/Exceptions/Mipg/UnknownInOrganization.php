<?php

namespace App\Office\Exceptions\Mipg;

use App\Exceptions\TranslatableException;

/**
 * The dependency or the person is not in the organization of Financiero.
 */
class UnknownInOrganization extends TranslatableException
{
    /**
     * @param  'dependency'|'person'  $what
     */
    public function __construct(string $what)
    {
        parent::__construct('exceptions.office.unknown_in_organization.'.$what);
    }
}
