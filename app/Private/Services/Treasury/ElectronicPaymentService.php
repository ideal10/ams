<?php

namespace App\Private\Services\Treasury;

use App\Admin\Models\ElectronicPaymentSetting;

/**
 * Electronic Payment Service
 */
class ElectronicPaymentService
{
    public function __construct(
        protected ElectronicPaymentSetting $settings
    ) {

    }
}
