<?php

namespace Tests\Office\Feature\Parties\Concerns;

use App\Office\Services\Financiero\Bridge\Messages\TercerosSave;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Http;

/**
 * A Financiero that shares its third parties, and how it answers (see
 * `FinancieroTerceros`).
 */
trait FakesFinancieroTerceros
{
    protected function financieroSharesTerceros(): void
    {
        $this->financieroSpeaks(capabilities: [TercerosSave::CAPABILITY]);
    }

    /**
     * @param  array<string, mixed>  $tercero  overrides
     */
    protected function saved(array $tercero = [], bool $isNew = false): PromiseInterface
    {
        return Http::response(['ok' => true, 'outcome' => 'recorded', 'code' => null, 'retryable' => false, 'message' => 'Tercero guardado.', 'created' => $isNew, 'tercero' => $this->tercero($tercero)], $isNew ? 201 : 200);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function tercero(array $overrides = []): array
    {
        return [
            'financiero_id' => 41,
            'identification_number' => '1006',
            'document_type' => '13',
            'verification_digit' => '',
            'person_type' => 'natural',
            'first_name' => 'ANA',
            'middle_name' => '',
            'first_surname' => 'PEREZ',
            'second_surname' => '',
            'business_name' => '',
            'address' => 'CALLE 1',
            'phone' => '',
            'mobile_phone' => '300',
            'email' => 'ana@x.co',
            'website' => '',
            'department_code' => '41',
            'municipality_code' => '001',
            'tax_regime' => '2',
            'is_taxpayer' => true,
            'is_active' => true,
            'name' => 'ANA PEREZ',
            'fingerprint' => str_repeat('a', 64),
            ...$overrides,
        ];
    }
}
