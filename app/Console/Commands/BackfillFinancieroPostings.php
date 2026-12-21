<?php

namespace App\Console\Commands;

use App\Enums\TenantFeature;
use App\Models\Tenant;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Services\Financiero\Treasury\FinancieroElectronicPaymentVoucher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Financiero\Handlers\ElectronicPaymentVoucherHandler;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Builds the Financiero posting log for what was recorded before it existed,
 * from the sync columns (`financiero_*`) and the electronic payments'
 * `financiero_voucher` service data. Sends nothing to Financiero: failed and
 * never-sent vouchers come out `FAILED`, for staff to retry from the screen,
 * and so does the reversal of an electronic payment that left `SUCCEEDED`.
 * Drain the queue first: a `Post*Voucher` job still queued makes its document
 * look already settled here (that job still sends it, see
 * `FinancieroPostingRecorder::queueFromLegacyJob()`).
 * Idempotent: a document that already has a voucher or reversal posting is
 * left alone.
 *
 * eCollect agreement installments (04) and other collections (03) are left
 * out: whether staff already booked them in Financiero is not recorded.
 */
class BackfillFinancieroPostings extends Command
{
    private const NEVER_SENT = 'No voucher attempt was recorded before the posting log.';

    private const REVERSAL_OWED = 'The payment stopped being succeeded before the posting log; its voucher was never reversed from AMS.';

    protected $signature = 'treasury:backfill-financiero-postings
        {--tenant= : Only process the given tenant ID (defaults to all active tenants)}';

    protected $description = 'Build the Financiero posting log from the sync columns kept before it existed';

    public function handle(FinancieroPostingRecorder $postings): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::where('is_active', true)->get();

        $failed = 0;

        foreach ($tenants as $tenant) {
            if (! TenantFeature::FinancieroPostingLog->active($tenant)) {
                $this->line("{$tenant->id}: skipped, ".TenantFeature::FinancieroPostingLog->value.' is off');

                continue;
            }

            try {
                tenancy()->initialize($tenant);

                $before = FinancieroPosting::count();

                AgreementPayment::query()->lazyById()->each(fn (AgreementPayment $payment) => $this->withVoucherColumns($postings, $payment, $payment->reversed_at !== null, ['id_recibos' => $payment->financiero_receipt_ids]));
                Forgiveness::withTrashed()->lazyById()->each(fn (Forgiveness $document) => $this->withVoucherColumns($postings, $document, $document->trashed(), ['numerotipo' => $document->financiero_voucher_number], $document->resolution_number !== null));
                Exemption::withTrashed()->lazyById()->each(fn (Exemption $document) => $this->withVoucherColumns($postings, $document, $document->trashed(), ['numerotipo' => $document->financiero_voucher_number], $document->resolution_number !== null));
                ElectronicPayment::query()->with('payable')->lazyById()->each(fn (ElectronicPayment $payment) => $this->electronicPayment($postings, $payment));
                PaymentReceipt::query()->lazyById()->each(fn (PaymentReceipt $receipt) => $this->once($receipt, fn () => $postings->adopt(
                    $receipt,
                    FinancieroPostingOperation::VOUCHER,
                    FinancieroPostingStatus::EXTERNAL,
                    ['financiero_reference' => ['financiero_receipt_number' => $receipt->financiero_receipt_number], 'posted_at' => $receipt->created_at],
                )));

                $this->info("{$tenant->id}: ".(FinancieroPosting::count() - $before).' posting(s) rebuilt');
            } catch (Throwable $e) {
                $failed++;

                Log::error("Backfilling Financiero postings failed for tenant {$tenant->id}", ['exception' => $e]);
                $this->error("{$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Abonos and settlements: `financiero_synced_at` says the last call went
     * through, `financiero_sync_error` that it failed. A document with
     * neither was never sent: one imported or received from Financiero
     * (already booked there), or one whose voucher is still owed.
     *
     * @param  array<string, mixed>  $reference
     */
    private function withVoucherColumns(FinancieroPostingRecorder $postings, Model $document, bool $reversed, array $reference, bool $imported = false): void
    {
        $this->once($document, function () use ($postings, $document, $reversed, $reference, $imported): void {
            $synced = $document->financiero_synced_at !== null;
            $error = $document->financiero_sync_error;

            if (! $synced && $error === null) {
                $postings->adopt($document, FinancieroPostingOperation::VOUCHER, $imported || $document instanceof AgreementPayment
                    ? FinancieroPostingStatus::EXTERNAL
                    : ($reversed ? FinancieroPostingStatus::SKIPPED : FinancieroPostingStatus::FAILED), [
                        'last_error' => $imported || $document instanceof AgreementPayment || $reversed ? null : self::NEVER_SENT,
                    ]);

                return;
            }

            if (! $reversed) {
                $postings->adopt($document, FinancieroPostingOperation::VOUCHER, $synced && $error === null ? FinancieroPostingStatus::POSTED : FinancieroPostingStatus::FAILED, [
                    'financiero_reference' => $synced ? $reference : null,
                    'posted_at' => $synced && $error === null ? $document->financiero_synced_at : null,
                    'last_error' => $error,
                ]);

                return;
            }

            // Reversed: the columns describe the reversal, the last call made. The voucher it reverses went through.
            $postings->adopt($document, FinancieroPostingOperation::VOUCHER, FinancieroPostingStatus::POSTED);
            $postings->adopt($document, FinancieroPostingOperation::VOUCHER_REVERSAL, $error === null ? FinancieroPostingStatus::POSTED : FinancieroPostingStatus::FAILED, [
                'posted_at' => $error === null ? $document->financiero_synced_at : null,
                'last_error' => $error,
            ]);
        });
    }

    private function electronicPayment(FinancieroPostingRecorder $postings, ElectronicPayment $payment): void
    {
        if (! FinancieroElectronicPaymentVoucher::supports($payment->settledPayable())) {
            return;
        }

        $attempts = collect($payment->service_data ?? [])->where('action', ElectronicPaymentVoucherHandler::SERVICE_DATA_ACTION);
        $posted = $attempts->contains(fn (array $entry) => ($entry['data']['posted'] ?? false) === true);
        $succeeded = $payment->status === TransactionStatus::SUCCEEDED;

        if (! $succeeded && $attempts->isEmpty()) {
            return;
        }

        $this->once($payment, function () use ($postings, $payment, $attempts, $posted, $succeeded): void {
            $postings->adopt($payment, FinancieroPostingOperation::VOUCHER, match (true) {
                $posted => FinancieroPostingStatus::POSTED,
                $succeeded => FinancieroPostingStatus::FAILED,
                default => FinancieroPostingStatus::SKIPPED,
            }, [
                'attempts' => $attempts->count(),
                'last_error' => $posted ? null : ($attempts->last()['data']['error'] ?? self::NEVER_SENT),
            ]);

            // Even a failed attempt may have booked it. Left for staff to send: they may have undone it by hand already.
            if (! $succeeded) {
                $postings->adopt($payment, FinancieroPostingOperation::VOUCHER_REVERSAL, FinancieroPostingStatus::FAILED, [
                    'last_error' => self::REVERSAL_OWED,
                ]);
            }
        });
    }

    /**
     * Builds the document's postings unless it has any already. A reversal alone
     * counts: the document was withdrawn after the log existed, so its booking
     * cycle is being closed, and a voucher adopted now would open the next one.
     */
    private function once(Model $postable, callable $build): void
    {
        $exists = FinancieroPosting::query()
            ->where('postable_type', $postable->getMorphClass())
            ->where('postable_id', $postable->getKey())
            ->whereIn('operation', [FinancieroPostingOperation::VOUCHER, FinancieroPostingOperation::VOUCHER_REVERSAL])
            ->exists();

        if (! $exists) {
            DB::transaction($build);
        }
    }
}
