<?php

namespace Tests\Counter\Feature;

use App\Counter\Http\Controllers\Page\ElectronicPaymentController;
use App\Office\Http\Controllers\Api\Ecollect\InvoiceQueryController;
use App\Office\Http\Controllers\Api\Ecollect\PaymentNotificationController;
use App\Office\Http\Controllers\Api\EcollectWebhookController;
use App\Office\Http\Controllers\Api\WompiWebhookController;
use Tests\TestCase;

class ElectronicPaymentRouteTest extends TestCase
{
    public function test_initiate_and_webhook_routes_are_registered(): void
    {
        $this->assertRouteUses(
            'counter.property-tax.payment.initiate',
            ElectronicPaymentController::class.'@initiate'
        );

        $this->assertRouteUses(
            'counter.payment.result',
            ElectronicPaymentController::class.'@result'
        );

        $this->assertRouteUses(
            'office.api.v1.electronic-payments.ecollect.webhook',
            EcollectWebhookController::class
        );

        $this->assertRouteUses(
            'office.api.v1.electronic-payments.wompi.webhook',
            WompiWebhookController::class
        );

        $this->assertRouteUses(
            'office.api.legacy.v1.electronic-payments.ecollect.webhook',
            EcollectWebhookController::class
        );

        $this->assertRouteUses(
            'office.api.legacy.v1.electronic-payments.wompi.webhook',
            WompiWebhookController::class
        );

        $this->assertRouteUses(
            'office.api.v1.ecollect.invoices.query',
            InvoiceQueryController::class.'@store'
        );

        $this->assertRouteUses(
            'office.api.v1.ecollect.payments.store',
            PaymentNotificationController::class.'@store'
        );
    }
}
