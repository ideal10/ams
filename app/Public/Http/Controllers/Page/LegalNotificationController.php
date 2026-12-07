<?php

namespace App\Public\Http\Controllers\Page;

use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceGenerationMode;
use App\Private\Models\Treasury\PropertyTax\DocumentSetting;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Services\PiiRedactor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;

/**
 * Citizen-facing legal notifications ("Notificaciones Jurídicas"): official
 * property tax liquidation acts published for the persuasive invoices the
 * tenant issues (mass-generated, manual, or both; see the document settings).
 * Replaces the v0.1 NotificacionesController backed by facturas_masivas.
 */
class LegalNotificationController extends Controller
{
    protected const INERTIA_PREFIX = 'legal-notifications';

    public function __construct(
        protected PiiRedactor $redactor,
    ) {}

    public function index(Request $request): Response
    {
        $filter_search = $request->input('search');

        $notifications = $this->notificationQuery()
            ->search($filter_search)
            ->orderByDesc('consecutive')
            ->paginate(9)
            ->withQueryString();

        $this->redactor->startRedacting();
        $notifications = $notifications->through(function (PersuasiveInvoice $invoice) {
            $owner = $invoice->property?->latest_main_owner;

            return [
                'id' => $invoice->id,
                'consecutive' => $invoice->consecutive,
                'years' => $invoice->years,
                'created_at' => $invoice->created_at?->toDateString(),
                'cadastral_code' => $invoice->property?->cadastral_code,
                'address' => $invoice->property?->latest_record?->address,
                'owner' => $owner ? $this->redactor->redact($owner) : null,
            ];
        });

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'notifications' => $notifications,
        ]);
    }

    public function download(PersuasiveInvoice $invoice, Request $request): HttpResponse
    {
        abort_unless($this->notificationQuery()->whereKey($invoice->getKey())->exists(), 404);

        $invoice->load('assessments.details.conceptRate.concept', 'assessments.record', 'property', 'generation');

        return Pdf::view('pdf.treasury.property-tax.PersuasiveInvoice', [
            'invoice' => $invoice,
            'property' => $invoice->property,
            'latest_record' => $invoice->property?->latest_record,
            'main_owner' => $invoice->property?->owners()->mainAsOf(max($invoice->years))->first(),
            'owners' => $invoice->property?->owners()->latest()->get(),
            'documentSettings' => DocumentSetting::current(),
        ])
            ->driver('dompdf')
            ->name("notificacion-{$invoice->consecutive}.pdf")
            ->toResponse($request);
    }

    public function downloadBatch(Request $request): HttpResponse
    {
        $validated = $request->validate([
            'from' => 'required|integer|min:1',
            'to' => 'required|integer|gte:from',
        ]);

        $invoices = $this->notificationQuery()
            ->whereBetween('consecutive', [$validated['from'], $validated['to']])
            ->with('assessments.details.conceptRate.concept', 'assessments.record', 'property', 'generation')
            ->orderBy('consecutive')
            ->limit(200)
            ->get();

        abort_if($invoices->isEmpty(), 404);

        $entries = $invoices->map(fn (PersuasiveInvoice $invoice) => [
            'invoice' => $invoice,
            'property' => $invoice->property,
        ])->all();

        return Pdf::view('pdf.treasury.property-tax.OfficialLiquidationNoticeBundle', [
            'invoices' => $entries,
            'documentSettings' => DocumentSetting::current(),
        ])
            ->driver('dompdf')
            ->name("notificaciones-{$validated['from']}-{$validated['to']}.pdf")
            ->toResponse($request);
    }

    /**
     * Only the persuasive invoices issued the way the tenant's document
     * settings say it issues them are published as legal notifications: mass
     * generated, manual (one property at a time) or both. Invoices of a way
     * the tenant does not use stay staff-only. Only the latest invoice per
     * consecutive is shown when a consecutive was regenerated more than once;
     * manual and mass invoices share one consecutive series.
     */
    protected function notificationQuery(): Builder
    {
        $latestIds = DB::table('property_tax_persuasive_invoices')
            ->selectRaw('id')
            ->fromSub(function ($query) {
                $query->from('property_tax_persuasive_invoices')
                    ->whereNull('deleted_at')
                    ->selectRaw('id, ROW_NUMBER() OVER (PARTITION BY consecutive ORDER BY created_at DESC, id DESC) as rn');
            }, 'ranked')
            ->where('rn', 1);

        return PersuasiveInvoice::query()
            ->when(
                DocumentSetting::current()->persuasiveInvoiceGenerationMode(),
                fn (Builder $query, PersuasiveInvoiceGenerationMode $mode) => match ($mode) {
                    PersuasiveInvoiceGenerationMode::MASS => $query->whereNotNull('persuasive_invoice_generation_id'),
                    PersuasiveInvoiceGenerationMode::MANUAL => $query->whereNull('persuasive_invoice_generation_id'),
                    PersuasiveInvoiceGenerationMode::BOTH => $query,
                },
            )
            ->whereIn('id', $latestIds)
            ->with('property');
    }
}
