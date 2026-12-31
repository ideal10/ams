<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Legal-notification browsing over persuasive-invoice-generated invoices.
 * Replaces the v0.1 "Notificaciones Jurídicas" page that read facturas_masivas.
 */
class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->toString();

        $invoices = PersuasiveInvoice::query()
            ->notAnnulled()
            ->with(['property.owners', 'generation'])
            ->search($search)
            ->orderByDesc('consecutive')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('treasury/notifications/Index', [
            'invoices' => $invoices,
            'search' => $search,
        ]);
    }
}
