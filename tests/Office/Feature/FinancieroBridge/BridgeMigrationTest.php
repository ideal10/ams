<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Models\Tenant;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\TenantTestCase;

/**
 * The posting log as the release before the bridge left it, brought to the
 * bridge's columns and states.
 */
class BridgeMigrationTest extends TenantTestCase
{
    private const string LONG_AGO = '2026-12-10 09:00:00';

    public function test_the_log_gets_its_types_and_nothing_is_sent_again(): void
    {
        Http::fake();
        $invoicePayment = $this->electronicPayment(Invoice::create(['property_id' => PropertyFactory::new()->create()->id, 'consecutive' => 1, 'amount' => 1000, 'years' => [2024], 'due_date' => now()]));
        $icaPayment = $this->electronicPayment(IcaPayment::factory()->create());
        $this->migration()->down();

        $posted = $this->write('electronic_payment', $invoicePayment->id, 'voucher', 'posted', attempts: 1);
        $ica = $this->write('electronic_payment', $icaPayment->id, 'voucher', 'posted', attempts: 1);
        $icaReversal = $this->write('electronic_payment', $icaPayment->id, 'voucher_reversal', 'pending');
        $failed = $this->write('agreement_payment', '01ABONO', 'voucher', 'failed', attempts: 5, lastAttemptedAt: '2026-12-11 10:00:00');
        $rebuilt = $this->write('forgiveness', '01FORGIVENESS', 'voucher', 'failed');
        $receipt = $this->write('payment_receipt', '01RECEIPT', 'voucher', 'external');

        $this->migration()->up();

        $this->assertSame([
            [$posted, 'electronic_payment_voucher', 'out'],
            [$ica, 'ica_electronic_payment_voucher', 'out'],
            [$icaReversal, 'electronic_payment_voucher_reversal', 'out'],
            [$failed, 'agreement_payment_voucher', 'out'],
            [$rebuilt, 'forgiveness_voucher', 'out'],
            [$receipt, 'payment_receipt', 'in'],
        ], DB::table('financiero_postings')->orderBy('id')->get()->map(fn (object $row): array => [$row->id, $row->type, $row->direction])->all());

        $row = FinancieroPosting::findOrFail($failed);
        $this->assertSame(['failed', 'data.unclassified', true], [$row->status->value, $row->error_code, $row->may_be_booked]);
        $this->assertSame('2026-12-11 10:00:00', $row->first_failed_at->format('Y-m-d H:i:s'));
        $this->assertSame(self::LONG_AGO, $row->updated_at->format('Y-m-d H:i:s'));
        // Rebuilt from the old columns, which did not count the tries.
        $this->assertTrue(FinancieroPosting::findOrFail($rebuilt)->may_be_booked);
        $this->assertSame(self::LONG_AGO, FinancieroPosting::findOrFail($rebuilt)->first_failed_at->format('Y-m-d H:i:s'));
        $this->assertFalse(FinancieroPosting::findOrFail($posted)->may_be_booked);
        Http::assertNothingSent();
    }

    public function test_what_was_left_to_staff_becomes_the_booking_it_stands_for(): void
    {
        $this->migration()->down();

        $reversal = $this->leftToStaff('01A', 'voucher_reversal', 0);
        $voucher = $this->leftToStaff('01A', 'voucher', 1);
        $done = $this->leftToStaff('01B', 'voucher_reversal', 0, 'resolved');
        $taken = $this->leftToStaff('01C', 'voucher_reversal', 0);
        $this->write('electronic_payment', '01C', 'voucher_reversal', 'posted', attempts: 1);
        $other = $this->write('electronic_payment', '01D', 'manual_booking', 'manual_required', key: 'electronic_payment:01D:manual_booking:booking');

        $this->migration()->up();

        $read = fn (string $id): array => array_values((array) DB::table('financiero_postings')->where('id', $id)->select('operation', 'booking_cycle', 'idempotency_key', 'status', 'capability', 'type')->first());

        $this->assertSame(['voucher_reversal', 0, 'electronic_payment:01A:voucher_reversal:0', 'waiting', 'electronic_reversal', 'electronic_payment_voucher_reversal'], $read($reversal));
        $this->assertSame(['voucher', 1, 'electronic_payment:01A:voucher:1', 'waiting', 'booking_cycles', 'electronic_payment_voucher'], $read($voucher));
        $this->assertSame(['voucher_reversal', 0, 'electronic_payment:01B:voucher_reversal:0', 'resolved', null, 'electronic_payment_voucher_reversal'], $read($done));
        $this->assertSame(['manual_booking', 0, 'electronic_payment:01C:manual_booking:voucher_reversal:0', 'manual_required'], array_slice($read($taken), 0, 4));
        $this->assertSame(['manual_booking', 0, 'electronic_payment:01D:manual_booking:booking', 'manual_required'], array_slice($read($other), 0, 4));
    }

    public function test_a_payment_that_succeeded_again_is_not_reversed_by_itself(): void
    {
        $payment = $this->electronicPayment(IcaPayment::factory()->create());
        $this->migration()->down();
        $this->write('electronic_payment', $payment->id, 'voucher', 'posted', attempts: 1);
        $reversal = $this->leftToStaff($payment->id, 'voucher_reversal', 0);

        $this->migration()->up();

        $this->assertSame(['manual_booking', 'manual_required', null], array_values((array) DB::table('financiero_postings')->where('id', $reversal)->select('operation', 'status', 'capability')->first()));
    }

    public function test_the_columns_can_be_taken_away_again(): void
    {
        $waiting = $this->write('electronic_payment', '01A', 'voucher_reversal', 'waiting');
        $this->migration()->down();

        $status = DB::table('financiero_postings')->where('id', $waiting)->value('status');

        $this->assertFalse(Schema::hasColumn('financiero_postings', 'type'));
        $this->assertFalse(Schema::hasColumn('financiero_posting_attempts', 'http_status'));

        $this->migration()->up();

        $this->assertTrue(Schema::hasColumns('financiero_postings', ['type', 'payload', 'requested_by', 'may_be_booked']));
        $this->assertSame('manual_required', $status, 'The release before does not know that a posting waits.');
    }

    public function test_the_removed_switches_are_forgotten_and_the_others_are_kept(): void
    {
        $scope = Feature::serializeScope($this->tenant);
        $rows = fn () => DB::connection(config('tenancy.database.central_connection'))->table('features');
        foreach (['financiero-main-line', 'financiero-posting-log', 'treasury-ledger'] as $name) {
            $rows()->insert(['name' => $name, 'scope' => $scope, 'value' => 'true', 'created_at' => now(), 'updated_at' => now()]);
        }

        foreach (['2027_01_02_100000_remove_the_financiero_main_line_feature', '2027_01_02_110000_remove_the_financiero_posting_log_feature'] as $migration) {
            tenancy()->central(fn (?Tenant $tenant) => (require database_path("migrations/{$migration}.php"))->up());
        }

        $this->assertSame(['treasury-ledger'], $rows()->pluck('name')->all());
    }

    private function migration(): Migration
    {
        return require database_path('migrations/tenant/2027_01_02_100000_extend_financiero_postings_for_the_bridge.php');
    }

    private function electronicPayment(Model $payable): ElectronicPayment
    {
        return ElectronicPayment::create(['status' => 'succeeded', 'amount' => 1000, 'currency' => 'COP', 'payable_id' => $payable->getKey(), 'payable_type' => $payable->getMorphClass()]);
    }

    /**
     * As the recorder wrote what the entity's Financiero could not take.
     */
    private function leftToStaff(string $postableId, string $operation, int $cycle, string $status = 'manual_required'): string
    {
        return $this->write('electronic_payment', $postableId, 'manual_booking', $status, key: "electronic_payment:{$postableId}:manual_booking:{$operation}:{$cycle}", reference: ['booking_cycle' => $cycle]);
    }

    /**
     * @param  array<string, mixed>|null  $reference
     */
    private function write(string $postableType, string $postableId, string $operation, string $status, int $attempts = 0, ?string $lastAttemptedAt = null, ?string $key = null, ?array $reference = null): string
    {
        $id = strtolower((string) Str::ulid());

        DB::table('financiero_postings')->insert([
            'id' => $id,
            'postable_type' => $postableType,
            'postable_id' => $postableId,
            'operation' => $operation,
            'status' => $status,
            'idempotency_key' => $key ?? "{$postableType}:{$postableId}:{$operation}:0",
            'attempts' => $attempts,
            'last_attempted_at' => $lastAttemptedAt,
            'financiero_reference' => $reference === null ? null : json_encode($reference),
            'created_at' => self::LONG_AGO,
            'updated_at' => self::LONG_AGO,
        ]);

        return $id;
    }
}
