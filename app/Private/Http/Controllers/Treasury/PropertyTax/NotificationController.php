<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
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
            ->with(['property.owners', 'generation'])
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('consecutive', 'like', "%{$search}%")
                ->orWhereHas('property', fn ($p) => $p
                    ->where('cadastral_code', 'like', "%{$search}%")
                    ->orWhereHas('owners', fn ($o) => $o
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('identification_number', 'like', "%{$search}%")))))
            ->orderByDesc('consecutive')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('treasury/notifications/Index', [
            'invoices' => $invoices,
            'search' => $search,
        ]);
    }
}
