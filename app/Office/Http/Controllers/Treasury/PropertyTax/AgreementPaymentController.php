<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Exceptions\Treasury\LaterAgreementPaymentException;
use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Financiero\Treasury\FinancieroBankAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AgreementPaymentController extends Controller
{
    protected const ROUTE_PREFIX = 'office.treasury.properties.agreements';

    public function create(Property $property, Agreement $agreement, FinancieroBankAccounts $bankAccounts): Response
    {
        $installments = $agreement->installments()
            ->whereNull('paid_at')
            ->orderBy('number')
            ->get();

        return Inertia::render('treasury/properties/agreements/payments/Create', [
            'property' => $property,
            'agreement' => $agreement,
            'installments' => $installments,
            'bankAccounts' => $bankAccounts->all(),
            'defaultBankAccount' => EntitySetting::current()->bank_account,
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
            'installments.*.amount' => 'required|integer|min:1',
            'payment_method' => 'required|in:bank,cash',
            'bank_account' => ['nullable', 'required_if:payment_method,bank', 'string', 'max:50'],
            'paid_on' => 'required|date',
            'concept' => 'nullable|string|max:255',
        ]);

        $installmentAmounts = collect($validated['installments'])
            ->pluck('amount', 'id')
            ->all();

        AgreementPayment::record(
            $agreement,
            $installmentAmounts,
            $request->ip(),
            $request->user()->id,
            [
                'payment_method' => $validated['payment_method'],
                'bank_account' => $validated['payment_method'] === 'bank' ? $validated['bank_account'] : null,
                'paid_on' => $validated['paid_on'],
                'concept' => $validated['concept'] ?? null,
            ],
        );

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $agreement]);
    }

    public function reverse(Property $property, Agreement $agreement, AgreementPayment $payment): RedirectResponse
    {
        try {
            $payment->reverse();
        } catch (LaterAgreementPaymentException $e) {
            return back()->with('office.error', $e->getMessage());
        }

        return back();
    }
}
