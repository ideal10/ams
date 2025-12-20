<?php

namespace App\Organization\Http\Controllers\Treasury\Property;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Organization\Models\Treasury\PropertyTaxInvoice;
use App\Organization\Models\Treasury\Property;

class PropertyTaxInvoiceController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/property-tax-invoices';

    public function index(): Response
    {
        $invoices = PropertyTaxInvoice::withTrashed()
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX . '/Index', [
            'invoices' => $invoices
        ]);
    }

    public function create(Property $property): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Create', ['property' => $property]);
    }

    public function store(Request $request)
    {
        /*
        $data = $request->validate(['data' => 'required|array'])['data'];

        $data['pague_hasta'] = FacturaPredial::getPagueHasta(collect($data['liquidacion']['vigencias']));

        $old_liquidacion_id = OldLiquidacion::save($data['liquidacion'], $request->user()?->name ?? 'Usuario Publico');

        $facturaPredial = FacturaPredial::create([
            'id' => $old_liquidacion_id,
            'ip' => $request->ip(),
            'data' => array_merge($data, [
                'barcode' => FacturaPredial::generateBarcode(
                    $old_liquidacion_id,
                    $data['totales']['liquidacion'] ?? $data['liquidacion']['total_liquidacion'],
                    $data['pague_hasta']
                )
            ]),
            'user_id' => $request->user()?->id
        ]);

        return response()->json(['id' => $facturaPredial->id]);
        */
    }

    public function show(PropertyTaxInvoice $invoice): Response
    {
        return Inertia::render(static::INERTIA_PREFIX . '/Show', ['invoice' => $invoice]);

        /*
        if (($facturaPredial->data['private'] ?? false) && ! Auth::check()) {
            throw new UnauthorizedException();
        }

        return Pdf::loadView('pdf.factura_predial', [
            'facturaPredial' => (object) [
                'id' => $facturaPredial->id,
                'ip' => $facturaPredial->ip,
                'data' => $facturaPredial->data,
                'created_at' => $facturaPredial->created_at,
                'state' => ! $facturaPredial->trashed()
            ]
        ])->stream($facturaPredial->id . '_' . now()->format('YmdHis') . '_factura-de-pago.pdf');
        */
    }

    public function download(PropertyTaxInvoice $invoice)
    {
        //
    }

    public function trashedToggle(PropertyTaxInvoice $invoice): RedirectResponse
    {
        if ($invoice->trashed()) {
            $invoice->restore();
        } else {
            $invoice->delete();
        }

        return back();
    }

    public function destroy(PropertyTaxInvoice $invoice): RedirectResponse
    {
        return back();
    }
}
