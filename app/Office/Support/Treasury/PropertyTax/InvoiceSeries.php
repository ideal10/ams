<?php

namespace App\Office\Support\Treasury\PropertyTax;

use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Support\LocalDate;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The property tax invoices as one series: regular `Invoice`s and
 * `AuthorizedInvoice`s. They live in separate tables only because they are
 * built differently; they share one `consecutive` sequence (Financiero's
 * `idpredial`) and behave the same everywhere else, so whatever looks
 * invoices up by consecutive, checks for pending ones or lists a property's
 * invoices goes through here to see both kinds.
 *
 * Listed invoices carry a `kind` attribute: `invoice` or `authorized_invoice`.
 */
class InvoiceSeries
{
    public const KIND_INVOICE = 'invoice';

    public const KIND_AUTHORIZED_INVOICE = 'authorized_invoice';

    /**
     * @var array<string, class-string<Invoice|AuthorizedInvoice>>
     */
    public const MODELS = [
        self::KIND_INVOICE => Invoice::class,
        self::KIND_AUTHORIZED_INVOICE => AuthorizedInvoice::class,
    ];

    /**
     * The invoice of either kind holding the consecutive; the series never
     * hands the same number to both.
     */
    public static function findByConsecutive(int $consecutive, bool $withAnnulled = false): Invoice|AuthorizedInvoice|null
    {
        foreach (self::MODELS as $model) {
            $invoice = $model::query()
                ->when(! $withAnnulled, fn (Builder $query) => $query->notAnnulled())
                ->where('consecutive', $consecutive)
                ->first();

            if ($invoice !== null) {
                return $invoice;
            }
        }

        return null;
    }

    /**
     * The property's pending invoices of both kinds, newest first: unpaid,
     * not annulled, and still within their due date, without one, or with a
     * recent electronic payment still open (the rule
     * treasury:annul-expired-invoices follows).
     *
     * @return Collection<int, Invoice|AuthorizedInvoice>
     */
    public static function pending(Property|string $property, CarbonInterface $now): Collection
    {
        $propertyId = $property instanceof Property ? $property->getKey() : $property;

        return collect(self::MODELS)
            ->flatMap(fn (string $model) => $model::query()
                ->where('property_id', $propertyId)
                ->whereNull('paid_at')
                ->notAnnulled()
                ->where(fn (Builder $query) => $query
                    ->whereNull('due_date')
                    ->orWhere('due_date', '>=', LocalDate::startOfDay(LocalDate::of($now)))
                    ->orWhere(fn (Builder $open) => $open->withOpenElectronicPayment()))
                ->get())
            ->sortByDesc(fn (Invoice|AuthorizedInvoice $invoice) => [$invoice->created_at?->getTimestamp() ?? 0, $invoice->consecutive])
            ->values();
    }

    /**
     * The newest pending invoice, of either kind, carrying any of the years.
     *
     * @param  array<int>  $years
     */
    public static function pendingOverlapping(Property $property, array $years, CarbonInterface $now): Invoice|AuthorizedInvoice|null
    {
        return self::pending($property, $now)
            ->first(fn (Invoice|AuthorizedInvoice $invoice) => array_intersect($years, $invoice->years ?? []) !== []);
    }

    /**
     * Unpaid invoices of both kinds whose due date is before today and that
     * have no recent electronic payment still open.
     *
     * @return list<Builder>
     */
    public static function expiredQueries(int $openPaymentGraceHours): array
    {
        return array_map(fn (string $model) => $model::query()
            ->notAnnulled()
            ->whereNull('paid_at')
            ->where('due_date', '<', LocalDate::startOfDay())
            ->whereDoesntHave('electronicPayments', fn (Builder $payments) => $payments
                ->whereIn('status', $model::openPaymentStatuses())
                ->where('updated_at', '>=', now()->subHours($openPaymentGraceHours))),
            array_values(self::MODELS));
    }

    /**
     * One page of the property's invoices of both kinds, newest first.
     *
     * @return LengthAwarePaginator<int, Invoice|AuthorizedInvoice>
     */
    public static function paginateForProperty(Property $property, int $perPage, string $pageName = 'page', bool $withAnnulled = false): LengthAwarePaginator
    {
        $page = self::listing($property, $withAnnulled)->paginate($perPage, pageName: $pageName);

        return $page->setCollection(self::hydrate($page->getCollection(), $withAnnulled));
    }

    /**
     * Every invoice of both kinds the property has, newest first.
     *
     * @return Collection<int, Invoice|AuthorizedInvoice>
     */
    public static function allForProperty(Property $property, bool $withAnnulled = false): Collection
    {
        return self::hydrate(self::listing($property, $withAnnulled)->get(), $withAnnulled);
    }

    /**
     * The `kind` and id of every invoice of the property, both tables merged
     * and ordered newest first, so it pages as one list.
     */
    private static function listing(Property $property, bool $withAnnulled): QueryBuilder
    {
        $selects = collect(self::MODELS)->map(fn (string $model, string $kind) => $model::query()
            ->when(! $withAnnulled, fn (Builder $query) => $query->notAnnulled())
            ->where('property_id', $property->getKey())
            ->select(['id', 'consecutive', 'created_at'])
            ->selectRaw('? as kind', [$kind])
            ->toBase())
            ->values();

        $union = $selects->slice(1)->reduce(fn (QueryBuilder $carry, QueryBuilder $next) => $carry->unionAll($next), $selects->first());

        return DB::query()
            ->fromSub($union, 'property_invoices')
            ->orderByDesc('created_at')
            ->orderByDesc('consecutive');
    }

    /**
     * Loads the models behind listing rows, in the rows' order, each tagged
     * with its `kind`.
     *
     * @param  Collection<int, object{id: string, kind: string}>  $rows
     * @return Collection<int, Invoice|AuthorizedInvoice>
     */
    private static function hydrate(Collection $rows, bool $withAnnulled): Collection
    {
        $models = $rows->groupBy('kind')->flatMap(fn (Collection $kindRows, string $kind) => self::MODELS[$kind]::query()
            ->when(! $withAnnulled, fn (Builder $query) => $query->notAnnulled())
            ->whereKey($kindRows->pluck('id')->all())
            ->get()
            ->each(fn (Invoice|AuthorizedInvoice $invoice) => $invoice->setAttribute('kind', $kind))
            ->mapWithKeys(fn (Invoice|AuthorizedInvoice $invoice) => [$kind.':'.$invoice->getKey() => $invoice]));

        return $rows
            ->map(fn (object $row) => $models->get($row->kind.':'.$row->id))
            ->filter()
            ->values();
    }
}
