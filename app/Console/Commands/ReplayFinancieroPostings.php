<?php

namespace App\Console\Commands;

use App\Console\Concerns\WalksTenants;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Treasury\Financiero\FinancieroDryRun;
use App\Office\Services\Treasury\Financiero\FinancieroPostingDispatcher;
use App\Office\Support\LocalDate;
use DomainException;
use Illuminate\Console\Command;

/**
 * Sends again what staff could retry on the screen: one posting, or every one
 * of an entity that failed for the same reason. With `--dry-run` Financiero
 * says what it would book for each, and nothing changes.
 */
class ReplayFinancieroPostings extends Command
{
    use WalksTenants;

    protected $signature = 'financiero:replay
        {posting? : The ID of a single posting}
        {--tenant= : The tenant ID; needed to send several}
        {--code= : Only the ones that failed with this code, like data.period_closed}
        {--since= : Only the ones from this day on (Y-m-d)}
        {--dry-run : Ask Financiero what it would book, and send nothing}';

    protected $description = 'Send again the messages Financiero did not take';

    public function handle(FinancieroPostingDispatcher $dispatcher, FinancieroDryRun $dryRun): int
    {
        $id = $this->argument('posting');
        $since = $this->option('since');

        if ($id === null && ($this->option('tenant') === null || $this->option('code') === null)) {
            $this->error('Name a posting, or both --tenant and --code.');

            return self::INVALID;
        }

        if (validator(['since' => $since], ['since' => 'nullable|date_format:Y-m-d'])->fails()) {
            $this->error('--since must be a day, like 2026-12-31.');

            return self::INVALID;
        }

        $seen = $refused = 0;

        $exitCode = $this->walkTenants(function () use ($id, $since, $dispatcher, $dryRun, &$seen, &$refused): void {
            $postings = FinancieroPosting::query()
                ->when($id, fn ($query) => $query->whereKey($id))
                ->when($this->option('code'), fn ($query, string $code) => $query->where('error_code', $code)->whereIn('status', [FinancieroPostingStatus::FAILED, FinancieroPostingStatus::PENDING, FinancieroPostingStatus::WAITING]))
                ->when($since, fn ($query) => $query->where('created_at', '>=', LocalDate::startOfDay($since)))
                ->orderBy('id')
                ->get();

            foreach ($postings as $posting) {
                $seen++;

                try {
                    $this->option('dry-run') ? $this->simulate($dryRun, $posting) : $dispatcher->retry($posting);
                    $this->option('dry-run') ?: $this->info("{$posting->idempotency_key}: queued");
                } catch (BridgeException|DomainException $e) {
                    $refused++;
                    $this->error("{$posting->idempotency_key}: {$e->getMessage()}");
                }
            }
        });

        if ($seen === 0 && $exitCode === self::SUCCESS) {
            $this->warn('There is nothing to send.');

            return $id === null ? self::SUCCESS : self::FAILURE;
        }

        return $refused > 0 ? self::FAILURE : $exitCode;
    }

    /**
     * @throws BridgeException when it cannot be asked, or would be refused
     */
    private function simulate(FinancieroDryRun $dryRun, FinancieroPosting $posting): void
    {
        $answer = $dryRun->of($posting);

        if ($answer === null) {
            $this->info("{$posting->idempotency_key}: nothing left to book");

            return;
        }

        if (! $answer->isDone()) {
            throw new BridgeException($answer);
        }

        $this->info("{$posting->idempotency_key}: ".($answer->outcome === 'would_book' ? 'would be booked as' : 'is already booked'));

        if ($answer->outcome === 'would_book') {
            $this->table(['Account', 'Debit', 'Credit'], array_map(fn (array $entry): array => [$entry['account'], $entry['debit'], $entry['credit']], $answer->body['entries'] ?? []));
        }
    }
}
