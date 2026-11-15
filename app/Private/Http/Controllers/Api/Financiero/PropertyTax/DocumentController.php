<?php

namespace App\Private\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Services\Financiero\PropertyTax\BridgePresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Property tax payment documents (invoices and authorized invoices, which
 * share one consecutive series) as Financiero's cash desk, re-post pages and
 * reports read them, replacing the `tesoliquidapredial*` mirror. Documents are
 * identified by `consecutive`, which is Financiero's `idpredial` / the
 * `id_recaudo` of a property tax cash receipt.
 */
class DocumentController extends Controller
{
    private const MAX_LOOKUP = 5000;

    public function __construct(protected BridgePresenter $presenter) {}

    /**
     * One document with its payer and per-year amounts, and the neighbouring
     * consecutives for the cash desk's previous/next navigation.
     */
    public function show(Request $request, int $consecutive): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $document = $this->documents([$consecutive])->first() ?? abort(404);

        return response()->json($this->presenter->document($document) + [
            'previous_consecutive' => $this->neighbour($consecutive, '<'),
            'next_consecutive' => $this->neighbour($consecutive, '>'),
        ]);
    }

    /**
     * Many documents at once, for listings and re-post runs that start from
     * Financiero's own cash receipts. Unknown consecutives are listed apart.
     */
    public function lookup(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'consecutives' => 'required|array|max:'.self::MAX_LOOKUP,
            'consecutives.*' => 'integer',
        ]);

        $consecutives = array_values(array_unique(array_map('intval', $validated['consecutives'])));
        $documents = $this->documents($consecutives);

        return response()->json([
            'data' => $documents->map(fn ($document) => $this->presenter->document($document))->values(),
            'missing' => array_values(array_diff($consecutives, $documents->pluck('consecutive')->all())),
        ]);
    }

    /**
     * Documents of one kind, filtered by issue date, state and/or property,
     * oldest consecutive first, cursor-paginated.
     */
    public function index(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'document_type' => ['nullable', Rule::in(['invoice', 'authorized_invoice'])],
            'issued_from' => 'required_without:cadastral_code|nullable|date',
            'issued_to' => 'required_without:cadastral_code|nullable|date|after_or_equal:issued_from',
            'cadastral_code' => 'nullable|string',
            'state' => ['nullable', Rule::in(['open', 'paid', 'annulled'])],
            'per_page' => 'nullable|integer|min:1|max:500',
        ]);

        $model = ($validated['document_type'] ?? 'invoice') === 'invoice' ? Invoice::class : AuthorizedInvoice::class;

        $query = $model::withTrashed()
            ->with(BridgePresenter::documentRelations())
            ->when($validated['issued_from'] ?? null, fn (Builder $query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($validated['issued_to'] ?? null, fn (Builder $query, $to) => $query->whereDate('created_at', '<=', $to))
            ->when($validated['cadastral_code'] ?? null, fn (Builder $query, $code) => $query->whereIn(
                'property_id',
                Property::withTrashed()->where('cadastral_code', $code)->select('id'),
            ))
            ->when($validated['state'] ?? null, fn (Builder $query, $state) => match ($state) {
                'annulled' => $query->onlyTrashed(),
                'paid' => $query->withoutTrashed()->whereNotNull('paid_at'),
                'open' => $query->withoutTrashed()->whereNull('paid_at'),
            })
            ->orderBy('consecutive');

        $page = $query->cursorPaginate($validated['per_page'] ?? 100);

        return response()->json([
            'data' => collect($page->items())->map(fn ($document) => $this->presenter->document($document))->values(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    /**
     * Invoices and authorized invoices with these consecutives, annulled
     * ones included.
     *
     * @param  list<int>  $consecutives
     * @return \Illuminate\Support\Collection<int, Invoice|AuthorizedInvoice>
     */
    private function documents(array $consecutives)
    {
        $fetch = fn (string $model) => $model::withTrashed()
            ->with(BridgePresenter::documentRelations())
            ->whereIn('consecutive', $consecutives)
            ->get();

        return $fetch(Invoice::class)->concat($fetch(AuthorizedInvoice::class))->sortBy('consecutive')->values();
    }

    private function neighbour(int $consecutive, string $direction): ?int
    {
        $aggregate = $direction === '<' ? 'max' : 'min';
        $candidates = array_filter([
            Invoice::withTrashed()->where('consecutive', $direction, $consecutive)->{$aggregate}('consecutive'),
            AuthorizedInvoice::withTrashed()->where('consecutive', $direction, $consecutive)->{$aggregate}('consecutive'),
        ], fn ($value) => $value !== null);

        if ($candidates === []) {
            return null;
        }

        return (int) ($direction === '<' ? max($candidates) : min($candidates));
    }
}
