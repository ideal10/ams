<?php

namespace App\Office\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Office\Enums\Treasury\ElectronicPaymentKind;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Support\LocalDate;
use App\Office\Support\Treasury\ElectronicPaymentPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every payment citizens made online, whatever tax or document it was for.
 * Read-only: a payment changes only when its gateway reports it.
 */
class ElectronicPaymentController extends Controller
{
    public function __construct(private readonly ElectronicPaymentPresenter $presenter) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => ['nullable', Rule::enum(TransactionStatus::class)],
            'kind' => ['nullable', Rule::enum(ElectronicPaymentKind::class)],
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $payments = ElectronicPayment::query()
            ->with($this->payable())
            ->search($filters['search'] ?? null)
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['kind'] ?? null, fn (Builder $query, string $kind) => ElectronicPaymentKind::from($kind)->constrain($query))
            ->when($request->date('from'), fn (Builder $query, $from) => $query->where('created_at', '>=', LocalDate::startOfDay($from->toDateString())))
            ->when($request->date('to'), fn (Builder $query, $to) => $query->where('created_at', '<=', LocalDate::endOfDay($to->toDateString())))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ElectronicPayment $payment): array => $this->presenter->row($payment));

        return Inertia::render('treasury/electronic-payments/Index', [
            'payments' => $payments,
            'statuses' => $this->options(TransactionStatus::cases()),
            'kinds' => $this->options(ElectronicPaymentKind::cases()),
        ]);
    }

    public function show(ElectronicPayment $electronicPayment): Response
    {
        return Inertia::render('treasury/electronic-payments/Show', [
            'payment' => $this->presenter->detail($electronicPayment->load($this->payable())),
        ]);
    }

    /**
     * @return array<string, \Closure>
     */
    private function payable(): array
    {
        $withProperty = ['property' => fn ($property) => $property->withTrashed()];

        return ['payable' => fn (MorphTo $payable) => $payable->morphWith([
            Invoice::class => $withProperty,
            AuthorizedInvoice::class => $withProperty,
        ])];
    }

    /**
     * @param  list<TransactionStatus|ElectronicPaymentKind>  $cases
     * @return list<array{value: string, label: string}>
     */
    private function options(array $cases): array
    {
        return array_map(fn (TransactionStatus|ElectronicPaymentKind $case): array => ['value' => $case->value, 'label' => $case->label()], $cases);
    }
}
