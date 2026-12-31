<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Jobs\Treasury\BridgeMaintenance;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Treasury\Financiero\FinancieroPostingDispatcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Office\Feature\Concerns\ReadsBridgeExamples;
use Tests\TenantTestCase;

/**
 * The upkeep that runs every minute on the bridge's own worker. What it does
 * with a paused entity or a newer Financiero is in `SendingTest`.
 */
class BridgeMaintenanceTest extends TenantTestCase
{
    use ReadsBridgeExamples;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_the_command_queues_one_per_active_entity_on_the_bridges_queue(): void
    {
        $this->artisan('financiero:maintain')->assertExitCode(0);
        // The one before has not run yet, so this adds none.
        $this->artisan('treasury:dispatch-stalled-postings', ['--tenant' => $this->tenant->id])->assertExitCode(0);

        Queue::assertPushedOn('financiero', BridgeMaintenance::class, fn (BridgeMaintenance $job): bool => $job->tenantId === $this->tenant->id);
        Queue::assertPushed(BridgeMaintenance::class, 1);
        Http::assertNothingSent();
    }

    public function test_an_inactive_entity_is_left_out(): void
    {
        $this->tenant->update(['is_active' => false]);

        $this->artisan('financiero:maintain')->assertExitCode(0);

        Queue::assertNothingPushed();
    }

    public function test_postings_have_their_own_queue(): void
    {
        ProcessFinancieroPosting::dispatch($this->posting());

        Queue::assertPushedOn('financiero', ProcessFinancieroPosting::class);
    }

    public function test_it_proves_the_worker_is_alive(): void
    {
        $this->financieroSpeaks();
        $this->assertTrue(FinancieroBridgeState::current()->isStopped());

        $this->maintain();
        $this->assertFalse(FinancieroBridgeState::current()->isStopped());

        $this->travel(FinancieroBridgeState::WORKER_SILENT_MINUTES + 1)->minutes();
        $this->assertTrue(FinancieroBridgeState::current()->isStopped());
    }

    public function test_it_asks_for_the_health_every_five_minutes(): void
    {
        Http::fake(['*' => Http::response(['status' => 'ok'])]);
        $this->financieroSpeaks(contract: 0);

        $this->maintain();
        Http::assertNothingSent();

        $this->travel(6)->minutes();
        $this->maintain();
        $this->maintain();
        Http::assertSentCount(1);
    }

    public function test_what_lost_its_job_is_queued_oldest_first_and_not_again_the_next_minute(): void
    {
        $this->financieroSpeaks();
        $late = $this->posting();
        $this->travel(1)->minutes();
        $later = $this->posting();
        $failed = $this->posting(FinancieroPostingStatus::FAILED);
        $dead = $this->posting(FinancieroPostingStatus::PROCESSING);
        $this->travel(16)->minutes();
        $fresh = $this->posting();

        $this->maintain();

        $this->assertSame([$late->id, $later->id, $dead->id], Queue::pushed(ProcessFinancieroPosting::class)->map(fn (ProcessFinancieroPosting $job) => $job->posting->id)->all());
        $this->assertNull($fresh->fresh()->next_attempt_at);
        $this->assertSame(FinancieroPostingStatus::FAILED, $failed->fresh()->status);
        // A worker died on it: when that happened must not be forgotten.
        $this->assertNull($dead->fresh()->next_attempt_at);

        Queue::fake();
        $this->travel(1)->minutes();
        $this->maintain();
        Queue::assertNotPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job): bool => ! $job->posting->is($dead));
    }

    public function test_a_long_stop_does_not_flood_the_queue(): void
    {
        $this->financieroSpeaks();
        foreach (range(1, FinancieroPostingDispatcher::DISPATCH_LIMIT + 3) as $i) {
            $this->posting();
        }
        $this->travel(11)->minutes();

        $this->assertSame(FinancieroPostingDispatcher::DISPATCH_LIMIT, app(FinancieroPostingDispatcher::class)->dispatchDue());
        $this->assertSame(3, app(FinancieroPostingDispatcher::class)->dispatchDue());
    }

    public function test_financiero_is_asked_to_send_what_it_owes_every_time_also_while_paused(): void
    {
        $example = self::example('outbox_flush');
        $this->financieroSpeaks(capabilities: ['outbox']);
        FinancieroBridgeState::current()->update(['paused_at' => now(), 'paused_code' => 'config.accounts_missing', 'probe_at' => now()->addMinutes(5), 'health' => ['database' => true]]);
        Http::fake(['*' => Http::response($example['answers'][0]['body'])]);

        $this->maintain();
        $this->maintain();

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), $example['path']) && $request->data() === [] && ! $request->hasHeader('Idempotency-Key'));
        $this->assertSame(['database' => true, 'outbox' => ['sent' => 2, 'failed' => 0, 'pending' => 0, 'oldest_at' => null]], FinancieroBridgeState::current()->health);
        $this->assertSame(0, FinancieroPosting::count());
    }

    public function test_a_flush_that_fails_is_written_down_and_stops_nothing(): void
    {
        $this->financieroSpeaks(capabilities: ['outbox']);
        FinancieroBridgeState::current()->update(['health' => ['outbox' => ['pending' => 4, 'failed' => 1, 'oldest_at' => null]]]);
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $this->maintain();

        $outbox = FinancieroBridgeState::current()->health['outbox'];
        $this->assertSame(4, $outbox['pending']);
        $this->assertNotEmpty($outbox['error']);
        $this->assertFalse(FinancieroBridgeState::current()->isPaused());
    }

    public function test_a_financiero_without_an_outbox_is_not_asked(): void
    {
        Http::fake();
        $this->financieroSpeaks();

        $this->maintain();

        Http::assertNothingSent();
    }

    private function maintain(): void
    {
        app()->call([new BridgeMaintenance($this->tenant->id), 'handle']);
    }

    private function posting(FinancieroPostingStatus $status = FinancieroPostingStatus::PENDING): FinancieroPosting
    {
        static $number = 0;
        $number++;

        return FinancieroPosting::create([
            'type' => 'invoice_sync',
            'operation' => FinancieroPostingOperation::SYNC,
            'document_number' => (string) $number,
            'status' => $status,
            'idempotency_key' => "invoice:{$number}:sync:1",
        ]);
    }
}
