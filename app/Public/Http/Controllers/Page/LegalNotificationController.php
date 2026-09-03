<?php

namespace App\Public\Http\Controllers\Page;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Services\Financiero\Treasury\FinancieroTreasuryParameters;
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
 * property tax liquidation acts published for mass-generated invoices.
 * Replaces the v0.1 NotificacionesController backed by facturas_masivas.
 */
class LegalNotificationController extends Controller
{
    protected const INERTIA_PREFIX = 'legal-notifications';

    public function __construct(
        protected PiiRedactor $redactor,
        protected FinancieroTreasuryParameters $financieroParameters,
    ) {}

    public function index(Request $request): Response
    {
        $filter_search = $request->input('search');

        $notifications = $this->notificationQuery()
            ->when($filter_search, function (Builder $query) use ($filter_search) {
                $query->where(function (Builder $query) use ($filter_search) {
                    $query->where('consecutive', $filter_search)
                        ->orWhereHas('property', fn (Builder $q) => $q->where('cadastral_code', 'like', "%{$filter_search}%"))
                        ->orWhereHas('property.owners', function (Builder $q) use ($filter_search) {
                            $q->where('name', 'like', "%{$filter_search}%")
                                ->orWhere('identification_number', 'like', "%{$filter_search}%");
                        });
                });
            })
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
        $invoice->load('assessments.details.conceptRate.concept', 'assessments.record', 'property', 'generation');

        return Pdf::view('pdf.treasury.property-tax.PersuasiveInvoice', [
            'invoice' => $invoice,
            'property' => $invoice->property,
            'latest_record' => $invoice->property?->records()->latest()->first(),
            'main_owner' => $invoice->property?->owners()->main()->latest()->first(),
            'owners' => $invoice->property?->owners()->latest()->get(),
            'financiero' => $this->financieroParameters->get(),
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
            'financiero' => $this->financieroParameters->get(),
        ])
            ->driver('dompdf')
            ->name("notificaciones-{$validated['from']}-{$validated['to']}.pdf")
            ->toResponse($request);
    }

    /**
     * Only mass-generated invoices are published as legal notifications
     * (manually/individually-created invoices are staff-only, downloaded
     * through the private-subapp PersuasiveInvoiceController instead), and
     * only the latest invoice per consecutive is shown when a consecutive was
     * regenerated more than once.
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
            ->whereNotNull('persuasive_invoice_generation_id')
            ->whereIn('id', $latestIds)
            ->with('property');
    }
}
