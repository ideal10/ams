<?php

namespace App\Office\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Http\Requests\Treasury\ResolveFinancieroPostingRequest;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Financiero\FinancieroPostingAttempt;
use App\Office\Models\Treasury\Ledger\TransactionLine;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Financiero posting log: what AMS owes Financiero's Contabilidad, where
 * each booking stands, every attempt to send it, and the actions staff take
 * on the ones that need them (retry a failed one, confirm a manual booking).
 */
class FinancieroPostingController extends Controller
{
    /** The kinds of document a posting books, by filter key. */
    private const SOURCES = [
        'agreement_payment' => AgreementPayment::class,
        'electronic_payment' => ElectronicPayment::class,
        'forgiveness' => Forgiveness::class,
        'exemption' => Exemption::class,
        'payment_receipt' => PaymentReceipt::class,
    ];

    private const SOURCE_LABELS = [
        'agreement_payment' => 'Abono de acuerdo de pago',
        'electronic_payment' => 'Pago electrónico',
        'forgiveness' => 'Prescripción',
        'exemption' => 'Exoneración / exento',
        'payment_receipt' => 'Recibo de caja',
    ];

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(FinancieroPostingStatus::class)],
            'operation' => ['nullable', Rule::enum(FinancieroPostingOperation::class)],
            'source' => ['nullable', Rule::in(array_keys(self::SOURCES))],
            'attention' => ['nullable', 'boolean'],
            'identification' => ['nullable', 'string', 'max:50'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $postings = FinancieroPosting::query()
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['operation'] ?? null, fn (Builder $query, string $operation) => $query->where('operation', $operation))
            ->when($filters['source'] ?? null, fn (Builder $query, string $source) => $query->where('postable_type', (new (self::SOURCES[$source]))->getMorphClass()))
            ->when($request->boolean('attention'), fn (Builder $query) => $query->needingAttention())
            ->when($filters['identification'] ?? null, fn (Builder $query, string $identification) => $query
                ->whereHas('transaction.account', fn (Builder $query) => $query->where('taxpayer_identification', 'like', trim($identification).'%')))
            ->when($request->date('from'), fn (Builder $query, $from) => $query->where('created_at', '>=', $from->startOfDay()))
            ->when($request->date('to'), fn (Builder $query, $to) => $query->where('created_at', '<=', $to->endOfDay()))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (FinancieroPosting $posting) => $this->toRow($posting));

        return Inertia::render('treasury/financiero-postings/Index', [
            'postings' => $postings,
            'filters' => $filters,
            'statuses' => $this->enumOptions(FinancieroPostingStatus::cases()),
            'operations' => $this->enumOptions(FinancieroPostingOperation::cases()),
            'sources' => collect(self::SOURCE_LABELS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
        ]);
    }

    public function show(FinancieroPosting $financieroPosting): Response
    {
        $financieroPosting->load(['attemptLog' => fn ($query) => $query->latest('id'), 'attemptLog.trigger', 'resolver', 'transaction.lines', 'transaction.account']);
        $transaction = $financieroPosting->transaction;

        return Inertia::render('treasury/financiero-postings/Show', [
            'posting' => [
                ...$this->toRow($financieroPosting),
                'idempotency_key' => $financieroPosting->idempotency_key,
                'financiero_reference' => $financieroPosting->financiero_reference,
                'posted_at' => $financieroPosting->posted_at?->toIso8601String(),
                'resolved_by' => $financieroPosting->resolver?->name,
                'resolution_note' => $financieroPosting->resolution_note,
                'attempt_log' => $financieroPosting->attemptLog->map(fn (FinancieroPostingAttempt $attempt) => [
                    'id' => $attempt->id,
                    'started_at' => $attempt->started_at->toIso8601String(),
                    'finished_at' => $attempt->finished_at?->toIso8601String(),
                    'outcome' => $attempt->outcome,
                    'error' => $attempt->error,
                    'response' => $attempt->response,
                    'triggered_by' => $attempt->trigger?->name,
                ]),
                'transaction' => $transaction === null ? null : [
                    'consecutive' => $transaction->consecutive,
                    'kind' => $transaction->kind->label(),
                    'account_id' => $transaction->taxpayer_account_id,
                    'taxpayer' => $transaction->account->taxpayer_identification,
                    'lines' => $transaction->lines->map(fn (TransactionLine $line) => [
                        'fiscal_year' => $line->fiscal_year,
                        'concept' => $line->concept->label(),
                        'amount' => MoneyFactory::toDecimalString($line->amount),
                    ]),
                ],
            ],
        ]);
    }

    /**
     * Queues a failed (or stuck) posting again. Financiero is idempotent on
     * the posting's document, so a retry never books it twice.
     */
    public function retry(Request $request, FinancieroPosting $financieroPosting): RedirectResponse
    {
        $retried = DB::transaction(function () use ($financieroPosting): bool {
            $posting = FinancieroPosting::query()->whereKey($financieroPosting->id)->lockForUpdate()->firstOrFail();

            if (! $posting->isRetryable()) {
                return false;
            }

            $posting->update(['status' => FinancieroPostingStatus::PENDING]);

            return true;
        });

        if (! $retried) {
            return back()->withErrors(['error' => 'Solo se puede reintentar una contabilización fallida o detenida.']);
        }

        ProcessFinancieroPosting::dispatch($financieroPosting->fresh(), $request->user('office')->id);

        return back()->with('office.success', 'Contabilización enviada de nuevo a Financiero.');
    }

    /**
     * Staff confirm they booked by hand, in Financiero, what it has no
     * endpoint for.
     */
    public function resolve(ResolveFinancieroPostingRequest $request, FinancieroPosting $financieroPosting): RedirectResponse
    {
        $resolved = DB::transaction(function () use ($request, $financieroPosting): bool {
            $posting = FinancieroPosting::query()->whereKey($financieroPosting->id)->lockForUpdate()->firstOrFail();

            if (! $posting->isResolvable()) {
                return false;
            }

            $posting->update([
                'status' => FinancieroPostingStatus::RESOLVED,
                'posted_at' => now(),
                'resolved_by' => $request->user('office')->id,
                'resolution_note' => $request->validated('note'),
                'financiero_reference' => [
                    ...($posting->financiero_reference ?? []),
                    'manual_reference' => $request->validated('financiero_reference'),
                ],
            ]);

            return true;
        });

        if (! $resolved) {
            return back()->withErrors(['error' => 'Solo se puede marcar como registrada una contabilización que requiere registro manual.']);
        }

        return back()->with('office.success', 'Contabilización marcada como registrada en Financiero.');
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(FinancieroPosting $posting): array
    {
        $source = array_search($posting->postable_type, array_map(fn (string $class) => (new $class)->getMorphClass(), self::SOURCES), true);

        return [
            'id' => $posting->id,
            'created_at' => $posting->created_at?->toIso8601String(),
            'operation' => $posting->operation->value,
            'operation_label' => $posting->operation->label(),
            'status' => $posting->status->value,
            'status_label' => $posting->status->label(),
            'status_variant' => $posting->status->variant(),
            'source_label' => $source === false ? class_basename(Model::getActualClassNameForMorph($posting->postable_type)) : self::SOURCE_LABELS[$source],
            'document' => $this->describe($posting->loadPostable()),
            'attempts' => $posting->attempts,
            'last_attempted_at' => $posting->last_attempted_at?->toIso8601String(),
            'last_error' => $posting->last_error,
            'retryable' => $posting->isRetryable(),
            'resolvable' => $posting->isResolvable(),
        ];
    }

    private function describe(?Model $postable): string
    {
        return match (true) {
            $postable === null => '—',
            $postable instanceof AgreementPayment => "Abono Nro. {$postable->consecutive} del acuerdo Nro. ".($postable->agreement?->consecutive ?? '—'),
            $postable instanceof ElectronicPayment => trim(($postable->provider ?? '').' '.($postable->service_transaction_id ?? $postable->external_reference ?? $postable->id)).' — '.MoneyFactory::toDecimalString($postable->amount),
            $postable instanceof Forgiveness, $postable instanceof Exemption, $postable instanceof PaymentReceipt => "Nro. {$postable->consecutive}",
            default => (string) $postable->getKey(),
        };
    }

    /**
     * @param  list<FinancieroPostingStatus|FinancieroPostingOperation>  $cases
     * @return list<array{value: string, label: string}>
     */
    private function enumOptions(array $cases): array
    {
        return array_map(fn ($case): array => ['value' => $case->value, 'label' => $case->label()], $cases);
    }
}
