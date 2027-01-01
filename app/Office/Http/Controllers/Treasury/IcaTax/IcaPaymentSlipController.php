<?php

namespace App\Office\Http\Controllers\Treasury\IcaTax;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Services\Treasury\IcaTax\IcaDocuments;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Payment slips of a filed ICA declaration, and the payment staff record
 * from the bank's report, or undo.
 */
class IcaPaymentSlipController extends Controller
{
    public function __construct(private PaymentSlipService $slips) {}

    public function store(Request $request, Declaration $declaration): RedirectResponse
    {
        $data = $request->validate(['expires_on' => ['required', 'date', 'after_or_equal:'.LocalDate::today()]], [], ['expires_on' => 'fecha límite de pago']);

        $slip = $this->slips->issue($declaration, CarbonImmutable::parse($data['expires_on']), $request->user('office')?->id);

        return back()->with('office.success', "Recibo n.° {$slip->number} generado por ".MoneyFactory::toWholeUnitDecimalString($slip->total).'.');
    }

    public function registerPayment(Request $request, PaymentSlip $paymentSlip): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'paid_on' => ['required', 'date', 'before_or_equal:'.LocalDate::today()],
            'reference' => ['required', 'string', 'max:100'],
        ], [], ['amount' => 'valor pagado', 'paid_on' => 'fecha de pago', 'reference' => 'referencia']);

        $this->slips->recordPayment($paymentSlip, MoneyFactory::fromDecimalString((string) $data['amount']), CarbonImmutable::parse($data['paid_on']), $data['reference'], $request->user('office')?->id);

        return back()->with('office.success', "Pago del recibo n.° {$paymentSlip->number} registrado.");
    }

    public function undoPayment(Request $request, PaymentSlip $paymentSlip): RedirectResponse
    {
        $slip = $this->slips->undoPayment($paymentSlip, $request->user('office')?->id);

        return back()->with('office.success', "Pago del recibo n.° {$slip->number} deshecho: el recibo quedó ".mb_strtolower($slip->status->label()).'.');
    }

    public function download(Request $request, PaymentSlip $paymentSlip): HttpResponse
    {
        abort_if($paymentSlip->number === null, 404);

        return app(IcaDocuments::class)->slip($paymentSlip, $request);
    }
}
