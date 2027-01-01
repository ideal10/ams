<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\Property;
use App\Office\Services\Treasury\PropertyTaxCalculationInspector;
use App\Office\Support\LocalDate;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Developer screen that shows everything the property tax calculator resolves for a property, hidden
 * fiscal years included, without persisting anything. Only available while `app.debug` is on.
 */
class CalculationDebugController extends Controller
{
    public function __construct(
        protected PropertyTaxCalculationInspector $inspector,
    ) {}

    /**
     * Entry point of the debugging menu: no property yet, the page asks for one.
     */
    public function index(): Response
    {
        abort_unless(config('app.debug'), 404);

        return Inertia::render('treasury/property-tax/CalculationDebug', [
            'property' => null,
            'inspection' => null,
        ]);
    }

    public function show(Property $property, Request $request): Response
    {
        abort_unless(config('app.debug'), 404);

        $validated = $request->validate([
            'now' => 'nullable|date',
            'to' => 'nullable|date',
            'interest_enabled' => 'nullable|boolean',
            'incentive_discount_enabled' => 'nullable|boolean',
            'interest_discount_enabled' => 'nullable|boolean',
            'years' => 'nullable|array',
            'years.*' => 'integer|min:1900|max:2200',
        ]);

        $inspection = $this->inspector->inspect(
            property: $property,
            interest_enabled: $request->boolean('interest_enabled', true),
            incentive_discount_enabled: $request->boolean('incentive_discount_enabled', true),
            interest_discount_enabled: $request->boolean('interest_discount_enabled', true),
            to: isset($validated['to']) ? LocalDate::parse($validated['to']) : null,
            now: isset($validated['now']) ? LocalDate::parse($validated['now']) : null,
            years: isset($validated['years']) ? array_map('intval', $validated['years']) : null,
        );

        return Inertia::render('treasury/property-tax/CalculationDebug', [
            'property' => $property->only(['id', 'cadastral_code', 'registration_number']),
            'inspection' => $inspection,
        ]);
    }
}
