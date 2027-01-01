<?php

namespace App\Console\Commands;

use App\Models\Entity;
use App\Models\OAuthClient;
use App\Services\Identity\FinancieroUnavailable;
use App\Services\Identity\FinancieroUserImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Copies the users of each entity's Financiero (FinancieroUserImport). The
 * first real run opens registration for an entity, so the schedule only
 * refreshes the ones that someone already imported.
 */
class ImportFinancieroUsers extends Command
{
    protected $signature = 'identity:import-financiero-users
        {entity?* : Entity ids, slugs or subdomains}
        {--all : Every entity with a usable Financiero client}
        {--refresh : Only the entities already imported once}
        {--dry-run : Count without writing or opening registration}
        {--list : Also print the usernames behind the counts that need attention}';

    protected $description = "Import the users of the entities' Financieros, which opens registration for them";

    /** Counts whose usernames --list prints. */
    private const ATTENTION = ['without_number', 'with_letters', 'repeated', 'without_email', 'changed_number'];

    public function handle(FinancieroUserImport $import): int
    {
        $keys = (array) $this->argument('entity');

        if (($keys !== []) + $this->option('all') + $this->option('refresh') !== 1) {
            $this->error('Give entities, --all or --refresh (only one of them).');

            return self::INVALID;
        }

        $clients = OAuthClient::query()->usableFinanciero()->with('entity')->get();
        $failures = [];

        if ($this->option('refresh')) {
            $clients = $clients->whereNotNull('users_imported_at');
        } elseif ($keys !== []) {
            $chosen = collect($keys)->mapWithKeys(fn (string $key): array => [$key => $clients->firstWhere('entity_id', Entity::findByKey($key)?->getKey())]);
            $failures = $chosen->filter(fn (?OAuthClient $client): bool => $client === null)->map(fn (): string => 'no usable Financiero client (identity:client)')->all();
            $clients = $chosen->filter()->unique('id');
        }

        foreach ($clients->sortBy('entity.name') as $client) {
            try {
                $this->report($client, $import->run($client, (bool) $this->option('dry-run')));
            } catch (Throwable $e) {
                // A database error prints the people's data: only its class is kept.
                $reason = $e instanceof FinancieroUnavailable ? $e->getMessage() : 'not saved ('.$e::class.')';
                $failures[$client->entity->name] = $reason;
                Log::error('Financiero users were not imported', ['entity_id' => $client->entity_id, 'reason' => $reason]);
            }
        }

        foreach ($failures as $entity => $reason) {
            $this->error("{$entity}: {$reason}");
        }

        return $failures === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<string, list<string>>  $summary
     */
    private function report(OAuthClient $client, array $summary): void
    {
        $this->info($client->entity->name);
        $this->line('  '.collect(FinancieroUserImport::COUNTS)->map(fn (string $label, string $count): string => $label.': '.count($summary[$count]))->join(' · '));

        foreach ($this->option('list') ? self::ATTENTION : [] as $count) {
            if ($summary[$count] !== []) {
                $this->line('  '.FinancieroUserImport::COUNTS[$count].': '.implode(', ', $summary[$count]));
            }
        }
    }
}
