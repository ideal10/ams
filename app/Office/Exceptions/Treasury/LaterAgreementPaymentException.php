<?php

namespace App\Office\Exceptions\Treasury;

use App\Exceptions\TranslatableException;

/**
 * A later payment of the agreement stands, and that one is reversed first.
 */
class LaterAgreementPaymentException extends TranslatableException
{
    public function __construct()
    {
        parent::__construct('exceptions.office.treasury.property_tax.reverse_latest_agreement_payment_first');
    }
}
