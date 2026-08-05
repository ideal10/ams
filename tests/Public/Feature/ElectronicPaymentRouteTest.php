<?php

namespace Tests\Public\Feature;

use App\Private\Http\Controllers\Api\Ecollect\InvoiceQueryController;
use App\Private\Http\Controllers\Api\Ecollect\PaymentNotificationController;
use App\Private\Http\Controllers\Api\EcollectWebhookController;
use App\Private\Http\Controllers\Api\WompiWebhookController;
use App\Public\Http\Controllers\Page\ElectronicPaymentController;
use Tests\TestCase;

class ElectronicPaymentRouteTest extends TestCase
{
    public function test_initiate_and_webhook_routes_are_registered(): void
    {
        $this->assertRouteUses(
            'public.property-tax.payment.initiate',
            ElectronicPaymentController::class.'@initiate'
        );

        $this->assertRouteUses(
            'public.property-tax.payment.result',
            ElectronicPaymentController::class.'@result'
        );

        $this->assertRouteUses(
            'private.api.v1.electronic-payments.ecollect.webhook',
            EcollectWebhookController::class
        );

        $this->assertRouteUses(
            'private.api.v1.electronic-payments.wompi.webhook',
            WompiWebhookController::class
        );

        $this->assertRouteUses(
            'private.api.v1.ecollect.invoices.query',
            InvoiceQueryController::class.'@store'
        );

        $this->assertRouteUses(
            'private.api.v1.ecollect.payments.store',
            PaymentNotificationController::class.'@store'
        );
    }
}
