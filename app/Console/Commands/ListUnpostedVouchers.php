<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Treasury\FinancieroElectronicPaymentVoucher;
use App\Office\Services\Treasury\Financiero\Handlers\ElectronicPaymentVoucherHandler;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * Lists what still has to reach Financiero's Contabilidad: postings that
 * failed, wait for a manual booking or are stuck, and succeeded electronic
 * payments from before the posting log that never got their voucher (or got
 * one and then stopped being succeeded).
 */
class ListUnpostedVouchers extends Command
{
    protected $signature = 'treasury:list-unposted-vouchers
        {--tenant= : Only inspect the given tenant ID (defaults to all active tenants)}';

    protected $description = 'List Financiero postings that failed, wait for a manual booking or are stuck, and older electronic payments whose voucher never went out';

    public function handle(): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::where('is_active', true)->get();

        $rows = [];

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);

            try {
                FinancieroPosting::query()
                    ->where(fn ($query) => $query->needingAttention()->orWhere(fn ($query) => $query->stalled()))
                    ->orderBy('created_at')
                    ->lazy()
                    ->each(function (FinancieroPosting $posting) use ($tenant, &$rows): void {
                        $rows[] = [
                            $tenant->id,
                            $posting->postable_type === null
                                ? "{$posting->type} {$posting->document_number}"
                                : class_basename(Model::getActualClassNameForMorph($posting->postable_type)).' '.$posting->postable_id,
                            $posting->operation->value,
                            $posting->status->value.($posting->last_error ? ': '.$posting->last_error : ''),
                        ];
                    });

                $this->legacyElectronicPayments($tenant, $rows);
            } finally {
                tenancy()->end();
            }
        }

        if ($rows === []) {
            $this->info('Everything owed to Financiero has been booked.');

            return self::SUCCESS;
        }

        $this->table(['Tenant', 'Document', 'Operation', 'Problem'], $rows);

        return self::FAILURE;
    }

    /**
     * Electronic payments with no posting at all, judged by the voucher
     * attempts kept in their service data.
     *
     * @param  list<array<int, string>>  $rows
     */
    private function legacyElectronicPayments(Tenant $tenant, array &$rows): void
    {
        ElectronicPayment::query()
            ->with('payable')
            ->whereNotIn('id', FinancieroPosting::query()
                ->where('postable_type', (new ElectronicPayment)->getMorphClass())
                ->select('postable_id'))
            ->lazy()
            ->each(function (ElectronicPayment $payment) use ($tenant, &$rows): void {
                if (! FinancieroElectronicPaymentVoucher::supports($payment->settledPayable())) {
                    return;
                }

                $posted = collect($payment->service_data ?? [])
                    ->where('action', ElectronicPaymentVoucherHandler::SERVICE_DATA_ACTION)
                    ->contains(fn (array $entry) => ($entry['data']['posted'] ?? false) === true);
                $succeeded = $payment->status === TransactionStatus::SUCCEEDED;
                $document = 'ElectronicPayment '.$payment->id;

                if ($succeeded && ! $posted) {
                    $rows[] = [$tenant->id, $document, FinancieroPostingOperation::VOUCHER->value, 'voucher not posted'];
                } elseif (! $succeeded && $posted) {
                    $rows[] = [$tenant->id, $document, FinancieroPostingOperation::VOUCHER->value, 'voucher posted but payment no longer succeeded (needs reversal)'];
                }
            });
    }
}
