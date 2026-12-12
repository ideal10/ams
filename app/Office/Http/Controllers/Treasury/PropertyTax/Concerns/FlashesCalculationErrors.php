<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax\Concerns;

use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use Illuminate\Http\RedirectResponse;

trait FlashesCalculationErrors
{
    /**
     * Calculation failures whose fix lives on a settings page: the error
     * toast links there, keyed by the exception's translation key.
     *
     * @var array<string, array{label: string, route: string}>
     */
    private const CALCULATION_ERROR_ACTIONS = [
        'exceptions.office.treasury.no_applicable_interest_rate' => [
            'label' => 'office.treasury.flash_actions.interest_rates',
            'route' => 'office.treasury.interest_rates.index',
        ],
    ];

    /**
     * Sends staff back with the calculation failure flashed for the layout's
     * error toast, plus a link to the page that fixes it when there is one.
     */
    protected function backWithCalculationError(PropertyTaxCalculationException $exception): RedirectResponse
    {
        $redirect = back()->with('office.error', $exception->getMessage());
        $action = self::CALCULATION_ERROR_ACTIONS[$exception->translationKey()] ?? null;

        if ($action !== null) {
            $redirect->with('office.error_action', [
                'label' => __($action['label']),
                'href' => route($action['route']),
            ]);
        }

        return $redirect;
    }
}
