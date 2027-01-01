<?php

namespace App\Console\Commands;

use App\Office\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Office\Support\LocalDate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Stancl\Tenancy\Concerns\HasATenantArgument;
use Stancl\Tenancy\Concerns\TenantAwareCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class CreatePersuasiveInvoiceGeneration extends Command
{
    use HasATenantArgument, TenantAwareCommand {
        TenantAwareCommand::execute as protected runForTenant;
    }

    protected $signature = 'treasury:create-persuasive-invoice-generation
        {--name= : Generation name}
        {--from-consecutive= : Starting consecutive number for generated invoices}
        {--from-year= : Earliest fiscal year to include}
        {--to-year= : Latest fiscal year to include}
        {--minimum-debt= : Only include properties with at least this much debt}
        {--maximum-debt= : Only include properties with at most this much debt}
        {--property-type=* : Property type ID to include (repeatable; defaults to all)}
        {--now= : Reference date/time for the run (defaults to the current time)}
    ';

    protected $description = 'Create a persuasive invoice generation for a tenant and dispatch its generation job';

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (! tenancy()->find($this->argument('tenant'))) {
            $this->error("Tenant '{$this->argument('tenant')}' not found.");

            return self::FAILURE;
        }

        return $this->runForTenant($input, $output);
    }

    public function handle(): int
    {
        $now = null;

        if ($this->option('now')) {
            try {
                $now = LocalDate::parse($this->option('now'));
            } catch (\Throwable) {
                $this->error("Invalid --now value: '{$this->option('now')}'.");

                return self::FAILURE;
            }
        }

        $validator = Validator::make([
            'name' => $this->option('name'),
            'from_consecutive' => $this->option('from-consecutive'),
            'from_year' => $this->option('from-year'),
            'to_year' => $this->option('to-year'),
            'minimum_debt' => $this->option('minimum-debt'),
            'maximum_debt' => $this->option('maximum-debt'),
            'property_type_ids' => $this->option('property-type') ?: null,
        ], [
            'name' => 'nullable|string|max:255',
            'from_consecutive' => 'nullable|integer|min:1',
            'from_year' => 'nullable|integer|min:2000|max:2100',
            'to_year' => 'nullable|integer|min:2000|max:2100|gte:from_year',
            'minimum_debt' => 'nullable|numeric|min:0',
            'maximum_debt' => 'nullable|numeric|min:0',
            'property_type_ids' => 'nullable|array',
            'property_type_ids.*' => 'exists:property_types,id',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        // Options that weren't passed come through as null; drop them so
        // column defaults (e.g. from_consecutive) apply the same way they
        // would for an omitted field on the UI create form.
        $attributes = array_filter($validator->validated(), fn (mixed $value) => $value !== null);

        $generation = PersuasiveInvoiceGeneration::create($attributes);

        if ($now) {
            $generation->created_at = $now;
            $generation->save();
        }

        GenerateMassPersuasiveInvoices::dispatch($generation, $now);

        $this->info("Created persuasive invoice generation {$generation->id} for tenant ".tenant('id').'.');

        return self::SUCCESS;
    }
}
