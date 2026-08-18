<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Agreement;
use App\Private\Models\Treasury\PropertyTax\AgreementPayment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AgreementPaymentController extends Controller
{
    protected const ROUTE_PREFIX = 'private.treasury.properties.agreements';

    public function create(Property $property, Agreement $agreement): Response
    {
        $installments = $agreement->installments()
            ->whereNull('paid_at')
            ->orderBy('number')
            ->get();

        return Inertia::render('treasury/properties/agreements/payments/Create', [
            'property' => $property,
            'agreement' => $agreement,
            'installments' => $installments,
        ]);
    }

    public function store(Request $request, Property $property, Agreement $agreement): RedirectResponse
    {
        $validated = $request->validate([
            'installments' => 'required|array|min:1',
            'installments.*.id' => [
                'required',
                Rule::exists('property_tax_agreement_installments', 'id')
                    ->where('agreement_id', $agreement->id)
                    ->whereNull('paid_at'),
            ],
            'installments.*.amount' => 'required|numeric|min:0.01',
        ]);

        $installmentAmounts = collect($validated['installments'])
            ->pluck('amount', 'id')
            ->all();

        AgreementPayment::record(
            $agreement,
            $installmentAmounts,
            $request->ip(),
            $request->user()->id,
        );

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $agreement]);
    }

    public function reverse(Property $property, Agreement $agreement, AgreementPayment $payment): RedirectResponse
    {
        $payment->reverse();

        return back();
    }
}
