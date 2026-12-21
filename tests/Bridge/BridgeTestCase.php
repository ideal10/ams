<?php

namespace Tests\Bridge;

use App\Office\Enums\Treasury\FinancieroDifferenceStatus;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Jobs\Treasury\BridgeMaintenance;
use App\Office\Jobs\Treasury\CompareWithFinanciero;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroDifference;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Bridge\BridgeHealth;
use App\Office\Services\Financiero\MintFinancieroServiceToken;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\OfficeUserFactory;
use Money\Money;
use Tests\Bridge\Support\Cable;
use Tests\Bridge\Support\FinancieroApp;
use Tests\Bridge\Support\LocalServer;
use Tests\TenantTestCase;

/**
 * AMS and Financiero, both real, talking to each other over HTTP on throwaway
 * databases. AMS is this process, which sends, and a second one of itself on
 * the same test database, which Financiero calls; its queue is the database's
 * and its worker runs when the test says (`work()`). Each direction goes
 * through a cable the test can cut.
 *
 * Outside the default suites: `just test-bridge` runs it. Each test class is in
 * the group `bridge`, which PHPUnit does not inherit.
 */
abstract class BridgeTestCase extends TenantTestCase
{
    private const string TOKEN = 'token-of-the-bridge-suite';

    protected FinancieroApp $financiero;

    /** What AMS sends Financiero goes through it. */
    protected Cable $toFinanciero;

    /** What Financiero sends AMS goes through it. */
    protected Cable $toAms;

    protected OfficeUser $user;

    protected ?LocalServer $ams = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        $this->user = OfficeUserFactory::new()->create(['identification_number' => '1010']);
        $this->actingAs($this->user, 'office');
        $this->updateEntitySettings(['bank_account' => '111005']);

        $this->financiero = $this->financiero();
        $this->ams = LocalServer::start(
            ['-S', '127.0.0.1:{port}', '-t', public_path(), base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
            public_path(),
            ['QUEUE_CONNECTION' => 'database', 'LOG_CHANNEL' => 'stderr', 'DB_DATABASE' => config('database.connections.mysql.database'), ...$this->amsEnvironment()],
        );
        $this->toAms = Cable::to($this->ams->port);
        $this->financiero->connectToAms($this->toAms->port(), app(MintFinancieroServiceToken::class)($this->tenant));
        $this->financiero->configure($this->financieroEnvironment());
        $this->toFinanciero = Cable::to($this->financiero->serve(self::TOKEN));

        $this->tenant->update(['financiero_api_token' => self::TOKEN]);
        config([
            'queue.default' => 'database',
            'services.financiero' => ['scheme' => 'http', 'host' => 'localhost', 'port' => $this->toFinanciero->port()],
        ]);
        app(BridgeHealth::class)->refresh();
    }

    protected function tearDown(): void
    {
        if ($this->status()->isFailure() || $this->status()->isError()) {
            fwrite(STDERR, "\n--- Financiero ---\n".$this->financiero->output()."\n--- AMS ---\n".$this->ams?->output()."\n");
        }

        foreach ([$this->toFinanciero ?? null, $this->toAms ?? null] as $cable) {
            $cable?->remove();
        }

        $this->ams?->stop();

        if (isset($this->financiero)) {
            $this->financiero->stop();
        }

        parent::tearDown();
    }

    protected function financiero(): FinancieroApp
    {
        return new FinancieroApp;
    }

    /**
     * Variables the AMS server starts with, besides the ones every test needs;
     * `{port}` is its port.
     *
     * @return array<string, string>
     */
    protected function amsEnvironment(): array
    {
        return [];
    }

    /**
     * The same for Financiero, asked for once AMS is up.
     *
     * @return array<string, string>
     */
    protected function financieroEnvironment(): array
    {
        return [];
    }

    /**
     * Runs the worker until nothing is due.
     */
    protected function work(): void
    {
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'financiero,default', '--stop-when-empty' => true, '--sleep' => 0])->assertSuccessful();
    }

    /**
     * What happens in AMS every minute, as many minutes later.
     */
    protected function maintain(int $afterMinutes = 0): void
    {
        // Travelling stops the clock here, and what the AMS server queues a second later would not be due yet.
        if ($afterMinutes > 0) {
            $this->travel($afterMinutes)->minutes();
        }

        BridgeMaintenance::dispatch($this->tenant->id);
        $this->work();
    }

    /**
     * AMS asks Financiero for what it still has to tell, once it is time.
     */
    protected function deliverWhatIsOwed(): void
    {
        $this->financiero->books->exec("UPDATE ams_salidas SET proximo_intento = NOW() - INTERVAL 1 MINUTE WHERE estado = 'pendiente'");
        $this->maintain();
    }

    protected function pesos(Money $amount): string
    {
        return MoneyFactory::toWholeUnitDecimalString($amount);
    }

    /**
     * Financiero's copies of the invoices.
     *
     * @return list<array<string, string|null>>
     */
    protected function copies(): array
    {
        return $this->financiero->rows('SELECT estado, totaliquida FROM tesoliquidapredial ORDER BY idpredial');
    }

    /**
     * What each account ended with in Financiero's books, in pesos: debited
     * when positive. Accounts left at zero are out.
     *
     * @return array<string, int>
     */
    protected function balances(): array
    {
        $balances = [];

        foreach ($this->financiero->rows(
            "SELECT d.cuenta, SUM(d.valdebito - d.valcredito) AS saldo FROM comprobante_det d
               JOIN comprobante_cab c ON c.tipo_comp = d.tipo_comp AND c.numerotipo = d.numerotipo AND c.estado = '1'
              GROUP BY d.cuenta HAVING saldo <> 0 ORDER BY d.cuenta"
        ) as $row) {
            $balances[$row['cuenta']] = (int) $row['saldo'];
        }

        return $balances;
    }

    /**
     * That these are the cash receipts that stand in Financiero, in the order
     * they were made, and that its books took in that money and balance.
     *
     * @param  list<string>  $amounts
     */
    protected function assertBooked(array $amounts): void
    {
        $this->assertSame($amounts, array_column($this->financiero->rows("SELECT valor FROM tesoreciboscaja WHERE estado = 'S' ORDER BY id_recibos"), 'valor'));
        $books = $this->balances();
        $this->assertSame([array_sum($amounts), 0], [($books['111005'] ?? 0) + ($books['110501'] ?? 0), array_sum($books)]);
    }

    /**
     * What the bridge account of the agreements holds.
     */
    protected function bridgeBalance(): int
    {
        return $this->balances()['290503'] ?? 0;
    }

    /**
     * What the comparison of the next night leaves open, its repairs sent.
     *
     * @return list<array{string, string}> each by its kind and document
     */
    protected function compareTomorrow(): array
    {
        $this->travel(1)->days();
        CompareWithFinanciero::dispatch($this->tenant->id);
        $this->work();
        $this->assertTrue(FinancieroBridgeState::current()->compared_at?->isSameMinute(now()), 'The comparison did not reach its end.');

        return FinancieroDifference::query()
            ->whereIn('status', [FinancieroDifferenceStatus::OPEN, FinancieroDifferenceStatus::APPROVED])
            ->orderBy('id')->get()
            ->map(fn (FinancieroDifference $difference): array => [$difference->kind->value, "{$difference->document_type} {$difference->document_number}"])
            ->all();
    }

    /**
     * That nothing AMS had to tell or was told is left undone, and that both
     * sides then say the same.
     */
    protected function assertEverythingIsTold(): void
    {
        $this->assertSame([], FinancieroPosting::query()
            ->whereNotIn('status', [FinancieroPostingStatus::POSTED, FinancieroPostingStatus::SKIPPED, FinancieroPostingStatus::EXTERNAL])
            ->get(['idempotency_key', 'status', 'error_code', 'last_error'])->toArray());
        $this->assertSame([], $this->financiero->rows("SELECT llave, estado, codigo FROM ams_salidas WHERE estado NOT IN ('enviado', 'resuelto')"));
        $this->assertTrue($this->toFinanciero->isIntact() && $this->toAms->isIntact(), 'A cut the test asked for was not made.');
        $this->assertSame([], $this->compareTomorrow());
    }
}
