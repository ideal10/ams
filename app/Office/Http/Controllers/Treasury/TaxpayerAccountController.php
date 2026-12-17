<?php

namespace App\Office\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Enums\Treasury\Ledger\TaxType;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\Ledger\TransactionLine;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use App\Office\Services\Treasury\Ledger\TreasuryLedger;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Taxpayer accounts of the treasury ledger: each taxpayer's balance per tax
 * (owed or in favor), what is still owed per fiscal year and concept, and
 * every transaction that moved it.
 */
class TaxpayerAccountController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'identification' => ['nullable', 'string', 'max:50'],
            'tax_type' => ['nullable', Rule::enum(TaxType::class)],
        ]);

        $accounts = TaxpayerAccount::query()
            ->when($filters['identification'] ?? null, fn (Builder $query, string $identification) => $query->where('taxpayer_identification', 'like', trim($identification).'%'))
            ->when($filters['tax_type'] ?? null, fn (Builder $query, string $taxType) => $query->where('tax_type', $taxType))
            ->withSum('lines as balance', 'treasury_transaction_lines.amount')
            ->orderBy('taxpayer_identification')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (TaxpayerAccount $account) => [
                'id' => $account->id,
                'taxpayer_identification' => $account->taxpayer_identification,
                'taxpayer_name' => $account->taxpayer_name,
                'tax_type' => $account->tax_type->label(),
                'balance' => MoneyFactory::toDecimalString(MoneyFactory::fromDecimalString((string) ($account->balance ?? '0'))),
            ]);

        return Inertia::render('treasury/taxpayer-accounts/Index', [
            'accounts' => $accounts,
            'filters' => $filters,
            'unrecordedEvents' => LedgerEvent::query()->overdue()->count(),
            'taxTypes' => array_map(fn (TaxType $type) => ['value' => $type->value, 'label' => $type->label()], TaxType::cases()),
        ]);
    }

    public function show(TaxpayerAccount $taxpayerAccount, TreasuryLedger $ledger): Response
    {
        $creditBalance = MoneyFactory::fromDecimalString((string) ($taxpayerAccount->lines()
            ->where('concept', LedgerConcept::CREDIT_BALANCE)
            ->sum('treasury_transaction_lines.amount') ?: '0'))->negative();

        $transactions = $taxpayerAccount->transactions()
            ->with(['lines', 'creator'])
            ->withExists('reversal')
            ->latest('consecutive')
            ->paginate(20)
            ->through(fn (Transaction $transaction) => [
                'id' => $transaction->id,
                'consecutive' => $transaction->consecutive,
                'kind' => $transaction->kind->value,
                'kind_label' => $transaction->kind->label(),
                'occurred_on' => $transaction->occurred_on->toDateString(),
                'amount' => MoneyFactory::toDecimalString($transaction->amount),
                'notes' => $transaction->notes,
                'reversed' => (bool) $transaction->reversal_exists,
                'created_by' => $transaction->creator?->name,
                'lines' => $transaction->lines->map(fn (TransactionLine $line) => [
                    'fiscal_year' => $line->fiscal_year,
                    'period' => $line->period,
                    'concept' => $line->concept->label(),
                    'concept_code' => $line->concept_code,
                    'amount' => MoneyFactory::toDecimalString($line->amount),
                ]),
            ]);

        return Inertia::render('treasury/taxpayer-accounts/Show', [
            'account' => [
                'id' => $taxpayerAccount->id,
                'taxpayer_identification' => $taxpayerAccount->taxpayer_identification,
                'taxpayer_name' => $taxpayerAccount->taxpayer_name,
                'tax_type' => $taxpayerAccount->tax_type->label(),
                'balance' => MoneyFactory::toDecimalString($taxpayerAccount->balance()),
                'credit_balance' => MoneyFactory::toDecimalString($creditBalance),
            ],
            'outstanding' => array_map(fn (LedgerEntry $entry) => [
                'fiscal_year' => $entry->fiscalYear,
                'period' => $entry->period,
                'concept' => $entry->concept->label(),
                'concept_code' => $entry->conceptCode,
                'amount' => MoneyFactory::toDecimalString($entry->amount),
            ], $ledger->outstanding(Transaction::query()->where('taxpayer_account_id', $taxpayerAccount->id))),
            'transactions' => $transactions,
        ]);
    }
}
