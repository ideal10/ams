<?php

namespace App\Office\Services\Treasury;

use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\ElectronicPaymentSetting;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Wompi Electronic Payment Service
 *
 * Unlike eCollect, initiating a Wompi payment requires no outbound HTTP
 * call: the citizen is redirected to Wompi's hosted Web Checkout via a
 * locally-built, signed URL. Wompi only assigns a transaction ID once
 * checkout completes, which is reported back through the webhook.
 */
class WompiElectronicPaymentService implements ElectronicPaymentGateway
{
    protected const CHECKOUT_ENDPOINT = 'https://checkout.wompi.co/p/';

    protected const PRODUCTION_ENDPOINT = 'https://production.wompi.co/v1';

    protected const TEST_ENDPOINT = 'https://sandbox.wompi.co/v1';

    public function __construct(
        protected ElectronicPaymentSetting $settings
    ) {
        if ($this->settings->type !== 'wompi') {
            throw new \InvalidArgumentException('Invalid payment service settings type: '.$this->settings->type);
        }
    }

    protected function getEndpoint(): string
    {
        return $this->settings->test_mode ? self::TEST_ENDPOINT : self::PRODUCTION_ENDPOINT;
    }

    /**
     * Build the signed Web Checkout redirect URL and store it as the
     * payment's `payment_url`, mirroring eCollect's `createTransaction()`
     * contract (return `true`/`false`, never throw).
     */
    public function createTransaction(ElectronicPayment $payment): bool
    {
        try {
            $reference = $payment->id;
            $amountInCents = MoneyFactory::toWholeUnitCentsString($payment->amount);
            $currency = $payment->currency ?? 'COP';

            $signature = hash('sha256', $reference.$amountInCents.$currency.$this->settings->integrity_secret);

            $payment->payment_url = self::CHECKOUT_ENDPOINT.'?'.http_build_query([
                'public-key' => $this->settings->public_key,
                'currency' => $currency,
                'amount-in-cents' => $amountInCents,
                'reference' => $reference,
                'signature:integrity' => $signature,
                'redirect-url' => $payment->redirect_url,
            ]);

            $payment->insertServiceData('create_transaction', ['reference' => $reference]);
            $payment->updateStatus(TransactionStatus::PROCESSING);

            return true;
        } catch (\Throwable $e) {
            $payment->insertServiceData('create_transaction', ['exception' => (string) $e]);
            $payment->status = TransactionStatus::ERROR;
            $payment->save();

            return false;
        }
    }

    /**
     * Handle Wompi's `transaction.updated` webhook. Authenticity is
     * verified locally via the checksum (no callback to Wompi needed,
     * unlike eCollect's `verifySessionToken`).
     */
    public function updateTransaction(?ElectronicPayment $payment, Request $request): JsonResponse
    {
        try {
            if ($payment === null) {
                throw new \InvalidArgumentException;
            }

            $validated = Validator::make($request->all(), [
                'event' => 'required|string',
                'data.transaction.id' => 'required|string',
                'data.transaction.status' => 'required|string',
                'data.transaction.reference' => 'required|string',
                'data.transaction.amount_in_cents' => 'required|integer',
                'signature.checksum' => 'required|string',
                'signature.properties' => 'required|array',
                'signature.timestamp' => 'required',
            ])->validate();

            // Checksum must cover the raw payload, not $validated: Wompi's
            // `signature.properties` can name fields (e.g. amount_in_cents)
            // we don't otherwise validate, and Validator::validate() strips
            // any field without an explicit rule.
            if (! $this->verifyChecksum($request->all())) {
                throw new \RuntimeException('Wompi webhook checksum verification failed.');
            }

            if ($validated['data']['transaction']['reference'] !== $payment->id) {
                throw new \RuntimeException('Wompi webhook reference mismatch.');
            }

            $status = match ($validated['data']['transaction']['status']) {
                'APPROVED' => TransactionStatus::SUCCEEDED,
                'DECLINED' => TransactionStatus::DECLINED,
                'VOIDED' => TransactionStatus::CANCELLED,
                'PENDING' => TransactionStatus::PROCESSING,
                default => TransactionStatus::ERROR,
            };

            if ($status === TransactionStatus::SUCCEEDED) {
                $reportedAmount = bcdiv((string) $validated['data']['transaction']['amount_in_cents'], '100', 2);

                if (! MoneyFactory::equalsWholeUnits($payment->amount, $reportedAmount)) {
                    throw new \RuntimeException("Wompi reported {$reportedAmount} but the payment is for ".MoneyFactory::toWholeUnitDecimalString($payment->amount).'.');
                }
            }

            $payment->service_transaction_id = $validated['data']['transaction']['id'];
            $payment->insertServiceData('update_transaction', $validated);
            $payment->updateStatus($status);

            return response()->json(['status' => 'ok']);
        } catch (\Throwable $e) {
            Log::warning('Wompi webhook rejected: '.$e->getMessage(), ['electronic_payment_id' => $payment?->id]);

            $payment?->insertServiceData('update_transaction', ['exception' => (string) $e]);
            $payment?->save();

            return response()->json(['status' => 'error'], 422);
        }
    }

    /**
     * Query Wompi's transaction endpoint directly, for a reconciliation
     * fallback if a webhook is ever missed. Mirrors eCollect's method of
     * the same name; not wired into anything by default, matching
     * eCollect's current unused status for it.
     *
     * @throws \RuntimeException
     */
    public function getTransactionInformation(string $transactionId): array
    {
        $response = Http::withToken($this->settings->private_key)
            ->get($this->getEndpoint()."/transactions/{$transactionId}");

        if ($response->failed()) {
            throw new \RuntimeException('Error getting transaction information: '.$response->body());
        }

        return $response->json();
    }

    /**
     * Recompute Wompi's checksum: SHA256 of the concatenated `data` field
     * values named in `signature.properties` (dotted paths, e.g.
     * `transaction.id`), followed by the timestamp and the events secret.
     */
    protected function verifyChecksum(array $payload): bool
    {
        $concatenated = '';

        foreach ($payload['signature']['properties'] as $property) {
            $concatenated .= (string) Arr::get($payload['data'], $property);
        }

        $concatenated .= $payload['signature']['timestamp'].$this->settings->events_secret;

        $computed = strtoupper(hash('sha256', $concatenated));

        return hash_equals($computed, strtoupper($payload['signature']['checksum']));
    }
}
