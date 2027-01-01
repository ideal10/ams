<?php

namespace App\Office\Services\Financiero\Bridge\Inbound;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Exceptions\Treasury\DocumentAnnulmentException;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\Money\MoneyFactory;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * The invoices a screen of Financiero asks for before it saves a payment, and
 * the annulment it sends when that payment was not saved. The annulment names
 * the invoice by the key that asked for it, since the screen may never have
 * known its number.
 */
class AuthorizedInvoices
{
    /** For the years an agreement's payment settles: agreements carry no administrative charge. */
    public const string AGREEMENT_PAYMENT = 'agreement_payment';

    public function __construct(
        private InboundMessages $messages,
        private InboundDocuments $documents,
        private PropertyTaxDocumentGenerationService $generation,
    ) {}

    public function create(Request $request): InboundAnswer
    {
        return $this->messages->handle($request, 'authorized_invoice', FinancieroPostingOperation::ISSUE, null, function (array $body, FinancieroPosting $message): InboundAnswer {
            $order = Validator::validate($body, [
                'account_statement_consecutive' => 'required|integer|min:1',
                'assessment_ids' => 'required|array|list|min:1',
                'assessment_ids.*' => 'required|string|distinct',
                'purpose' => 'nullable|in:'.self::AGREEMENT_PAYMENT,
            ]);

            // Locked before any plain read, whose snapshot would hide an invoice another message is creating for the same property.
            $statement = AccountStatement::query()->where('consecutive', $order['account_statement_consecutive'])->lockForUpdate()->first()
                ?? throw InboundRefusal::because('data.document_missing', 'El estado de cuenta no existe en AMS.');
            $statement->property()->lockForUpdate()->firstOrFail();

            if ($statement->assessments()->whereKey($order['assessment_ids'])->count() !== count($order['assessment_ids'])) {
                throw InboundRefusal::because('data.payload_invalid', 'Una de las vigencias pedidas no es de ese estado de cuenta.');
            }

            $invoice = $this->generation->generateAuthorizedInvoiceFromAccountStatement(
                $statement,
                $order['assessment_ids'],
                chargesAdministration: ($order['purpose'] ?? null) !== self::AGREEMENT_PAYMENT,
            );
            $message->pointTo($invoice);

            return InboundAnswer::done('recorded', 'Factura autorizada creada.', [
                'document_type' => InvoiceSeries::KIND_AUTHORIZED_INVOICE,
                'consecutive' => $invoice->consecutive,
                'amount' => MoneyFactory::toWholeUnitDecimalString($invoice->amount),
                'administrative_charge' => MoneyFactory::toWholeUnitDecimalString($invoice->administrative_charge ?? MoneyFactory::zero()),
                'years' => YearAmounts::forBridge($invoice->yearAmounts()),
            ], 201);
        });
    }

    public function annul(Request $request): InboundAnswer
    {
        return $this->messages->handle($request, 'invoice_annulment', FinancieroPostingOperation::ANNULMENT, 'consecutive', function (array $body, FinancieroPosting $message): InboundAnswer {
            $annulment = Validator::validate($body, [
                'invoice_key' => 'required|string',
                'document_type' => ['required', InboundDocuments::TYPE_RULE],
                'consecutive' => 'present|nullable|integer|min:1',
            ]);

            $invoice = $this->messages->undone($message, $annulment['invoice_key'])?->loadPostable()
                ?? ($annulment['consecutive'] === null ? null : $this->documents->locked($annulment['document_type'], (int) $annulment['consecutive']));

            if ($invoice === null) {
                return InboundAnswer::nothingToReverse('La factura no se alcanzó a crear; queda anotada la anulación.');
            }

            try {
                $invoice->annul();
            } catch (DocumentAnnulmentException $e) {
                throw $invoice->paid_at === null ? $e : $this->documents->paid($invoice);
            }

            $message->pointTo($invoice);

            return InboundAnswer::done('recorded', 'Documento anulado.', [
                'document_type' => $message->postable_type,
                'consecutive' => $invoice->consecutive,
            ]);
        });
    }
}
