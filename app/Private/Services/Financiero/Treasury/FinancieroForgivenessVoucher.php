<?php

namespace App\Private\Services\Financiero\Treasury;

use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Forgiveness;
use App\Private\Services\Financiero\FinancieroApiClient;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Non-blocking push of a forgiveness's accounting voucher into Financiero,
 * which remains the system of record for treasury accounting entries.
 */
class FinancieroForgivenessVoucher
{
    public function post(Forgiveness $forgiveness, Property $property): void
    {
        try {
            app(FinancieroApiClient::class)->post('/forgiveness-vouchers', [
                'codigo_catastro' => $property->cadastral_code,
                'resolution_number' => $forgiveness->resolution_number,
                'years' => $forgiveness->years,
                'amount' => MoneyFactory::toWholeUnitDecimalString($forgiveness->amount),
            ]);
        } catch (Throwable $e) {
            Log::error('FinancieroForgivenessVoucher post exception: '.$e->getMessage());
        }
    }
}
