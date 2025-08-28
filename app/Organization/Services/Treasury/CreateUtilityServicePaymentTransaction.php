<?php

namespace App\Organization\Services\Treasury;

use App\Organization\Services\Legacy\UtilityServices\UtilityServiceLegacyData;
use App\Organization\Services\Treasury\PaymentProcessors\Ecollect;

class CreateUtilityServicePaymentTransaction
{
    protected string $base_url;

    public function __construct(
        protected Ecollect $ecollect,
        protected UtilityServiceLegacyData $utilityService
    ) {}

    public function create(array $data): array
    {
        // Logic to create a payment transaction
        return [
            'id' => 1,
            'status' => 'success',
            'message' => 'Payment transaction created successfully',
        ];
    }
}
