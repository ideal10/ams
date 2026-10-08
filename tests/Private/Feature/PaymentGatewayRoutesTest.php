<?php

namespace Tests\Private\Feature;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentGatewayRoutesTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function gatewayRoutes(): array
    {
        return [
            'eCollect invoice query' => ['private.api.v1.ecollect.invoices.query'],
            'eCollect payment notification' => ['private.api.v1.ecollect.payments.store'],
            'eCollect webhook' => ['private.api.v1.electronic-payments.ecollect.webhook'],
            'Wompi webhook' => ['private.api.v1.electronic-payments.wompi.webhook'],
        ];
    }

    #[DataProvider('gatewayRoutes')]
    public function test_gateway_routes_use_their_own_rate_limit_not_the_financiero_one(string $routeName): void
    {
        $middleware = Route::getRoutes()->getByName($routeName)->middleware();

        $this->assertContains('throttle:payment-gateways', $middleware);
        $this->assertNotContains('throttle:financiero-api', $middleware);
    }
}
