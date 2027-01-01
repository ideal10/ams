<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Enums\Treasury\Ledger\TaxType;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use App\Office\Services\Treasury\Ledger\TreasuryLedger;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TenantTestCase;

/**
 * The ledger and posting migrations (2026-12-03) can reach a database before
 * the portal renames (2026-12-06), as in production, or after them, as in a
 * database that deployed the renames first. Both must end up the same.
 */
class TreasuryLedgerMigrationsTest extends TenantTestCase
{
    private const string LEDGER = '2026_12_03_*.php';

    private const string RENAMES = '2026_12_06_*.php';

    /** Extends the postings later on, so it is off while their table comes and goes. */
    private const string BRIDGE = '2027_01_02_100000_*.php';

    /** Points at the postings, so it is off too. */
    private const string DIFFERENCES = '2027_01_03_100000_*.php';

    /**
     * @var list<string>
     */
    private const array TABLES = [
        'taxpayer_accounts',
        'treasury_transactions',
        'treasury_transaction_lines',
        'treasury_ledger_events',
        'financiero_postings',
        'financiero_posting_attempts',
    ];

    public function test_the_ledger_ends_up_the_same_before_or_after_the_renames(): void
    {
        $this->rollBack(self::DIFFERENCES);
        $this->rollBack(self::BRIDGE);
        $this->rollBack(self::RENAMES);
        $this->rollBack(self::LEDGER);

        $this->migrate(self::LEDGER);
        $this->assertSame(['private_users'], $this->referencedUserTables());
        $this->writeLedgerRows(fn (string $model): string => str_replace('App\\Office\\', 'App\\Private\\', $model));
        $this->migrate(self::RENAMES);
        $ledgerFirst = [$this->schema(), $this->rows()];

        $this->rollBack(self::LEDGER);
        $this->migrate(self::LEDGER);
        $this->writeLedgerRows(fn (string $model): string => (new $model)->getMorphClass());
        $renamesFirst = [$this->schema(), $this->rows()];
        $this->migrate(self::BRIDGE);
        $this->migrate(self::DIFFERENCES);

        $this->assertSame($renamesFirst, $ledgerFirst);
        $this->assertSame(['office_users'], $this->referencedUserTables());
    }

    public function test_the_renames_can_be_rolled_back_without_the_ledger_tables(): void
    {
        $this->rollBack(self::DIFFERENCES);
        $this->rollBack(self::BRIDGE);
        $this->rollBack(self::LEDGER);
        $this->rollBack(self::RENAMES);

        $this->assertTrue(Schema::hasTable('private_users'));

        $this->migrate(self::LEDGER);
        $this->migrate(self::RENAMES);
        $this->migrate(self::BRIDGE);
        $this->migrate(self::DIFFERENCES);

        $this->assertSame(['office_users'], $this->referencedUserTables());
    }

    public function test_what_was_recorded_before_the_renames_is_not_recorded_again(): void
    {
        $source = (new PaymentReceipt)->forceFill(['id' => '01RECEIPT']);
        $account = TaxpayerAccount::factory()->create();
        $record = function () use ($source, $account): array {
            $entries = [new LedgerEntry(LedgerConcept::PROPERTY, MoneyFactory::fromDecimalString('1000'), 2026)];

            return [
                app(TreasuryLedger::class)->charge($account, $source, $entries)->id,
                app(FinancieroPostingRecorder::class)->adopt($source, FinancieroPostingOperation::VOUCHER, FinancieroPostingStatus::POSTED)->id,
            ];
        };
        $recorded = $record();

        $this->rollBack(self::RENAMES);
        $this->assertStringStartsWith('App\\Private\\Models\\', DB::table('treasury_transactions')->value('idempotency_key'));
        $this->assertStringStartsWith('App\\Private\\Models\\', DB::table('financiero_postings')->value('idempotency_key'));
        $this->migrate(self::RENAMES);

        $this->assertSame($recorded, $record());
        $this->assertSame(1, Transaction::count());
        $this->assertSame(1, FinancieroPosting::count());
    }

    /**
     * An agreement's charge and abono, its posting and its event, as the app
     * stores them.
     *
     * @param  callable(class-string<Model>): string  $type
     */
    private function writeLedgerRows(callable $type): void
    {
        $agreement = $type(Agreement::class);
        $payment = $type(AgreementPayment::class);

        DB::table('taxpayer_accounts')->insert(['id' => '01ACCOUNT', 'taxpayer_identification' => '123', 'tax_type' => TaxType::PROPERTY_TAX->value]);
        DB::table('treasury_transactions')->insert([
            ['id' => '01CHARGE', 'consecutive' => 1, 'taxpayer_account_id' => '01ACCOUNT', 'kind' => 'charge', 'source_type' => $agreement, 'source_id' => '01AGREEMENT', 'idempotency_key' => "{$agreement}:01AGREEMENT:charge:0", 'amount' => 1000, 'occurred_on' => '2026-12-03'],
            ['id' => '01PAYMENT', 'consecutive' => 2, 'taxpayer_account_id' => '01ACCOUNT', 'kind' => 'payment', 'source_type' => $payment, 'source_id' => '01ABONO', 'idempotency_key' => "{$payment}:01ABONO:payment:0", 'amount' => 600, 'occurred_on' => '2026-12-03'],
        ]);
        DB::table('financiero_postings')->insert(['id' => '01POSTING', 'transaction_id' => '01PAYMENT', 'postable_type' => $payment, 'postable_id' => '01ABONO', 'operation' => 'voucher', 'status' => 'posted', 'idempotency_key' => "{$payment}:01ABONO:voucher:0"]);
        DB::table('treasury_ledger_events')->insert(['stream' => "{$agreement}:01AGREEMENT", 'kind' => 'payment', 'source_type' => $payment, 'source_id' => '01ABONO', 'posting_id' => '01POSTING', 'occurred_on' => '2026-12-03']);
    }

    /**
     * @return array<string, array<string, list<array<string, mixed>>>>
     */
    private function schema(): array
    {
        return collect(self::TABLES)->mapWithKeys(fn (string $table): array => [$table => [
            'columns' => Schema::getColumns($table),
            'indexes' => Schema::getIndexes($table),
            'foreign_keys' => collect(Schema::getForeignKeys($table))->sortBy('name')->values()->all(),
        ]])->all();
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function rows(): array
    {
        return collect(self::TABLES)->mapWithKeys(fn (string $table): array => [
            $table => DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all(),
        ])->all();
    }

    /**
     * @return list<string>
     */
    private function referencedUserTables(): array
    {
        return collect(self::TABLES)
            ->flatMap(fn (string $table): array => Schema::getForeignKeys($table))
            ->whereIn('foreign_table', ['private_users', 'office_users'])
            ->pluck('foreign_table')
            ->unique()
            ->values()
            ->all();
    }

    private function migrate(string $pattern): void
    {
        foreach ($this->migrations($pattern) as $migration) {
            $migration->up();
        }
    }

    private function rollBack(string $pattern): void
    {
        foreach (array_reverse($this->migrations($pattern)) as $migration) {
            $migration->down();
        }
    }

    /**
     * @return list<Migration>
     */
    private function migrations(string $pattern): array
    {
        return array_map(fn (string $path): Migration => require $path, glob(database_path("migrations/tenant/{$pattern}")));
    }
}
