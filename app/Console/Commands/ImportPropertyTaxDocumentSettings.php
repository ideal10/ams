<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Private\Models\Treasury\PropertyTax\DocumentSetting;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Throwable;

/**
 * One-time import of the property tax document settings AMS used to read
 * from Financiero at render time: the treasurer (`tesoparametros.nombreteso`),
 * the statute articles (`configbasica.art_predial` / `art_notificacion`,
 * turned into the persuasive invoice's legal basis and appeal texts), the
 * clearance certificate signer (`firmaspdf_det`, idfirmas 8) and the bank
 * barcode prefix and entity code (`codigosbarras` tipo 01).
 *
 * Values already set in AMS are kept unless --force is given, so the command
 * can be re-run safely after staff edit the settings.
 */
class ImportPropertyTaxDocumentSettings extends Command
{
    protected $signature = 'treasury:import-document-settings
        {--tenant=* : Tenant IDs to import (default: every active tenant)}
        {--force : Overwrite values already set in AMS}';

    protected $description = "Import each tenant's property tax document settings from its Financiero database";

    public function handle(): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::whereIn('id', $this->option('tenant'))->get()
            : Tenant::where('is_active', true)->get();

        $rows = [];
        $failed = false;

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);

            try {
                $imported = $this->import($tenant->legacyDatabase(), (bool) $this->option('force'));
                $rows[] = [$tenant->id, $imported === [] ? '—' : implode(', ', $imported)];
            } catch (Throwable $e) {
                $failed = true;
                $rows[] = [$tenant->id, 'failed: '.$e->getMessage()];
            } finally {
                $tenant->legacyDatabaseClose();
                tenancy()->end();
            }
        }

        $this->table(['Tenant', 'Imported'], $rows);

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Copies the Financiero values into the tenant's settings row.
     *
     * @return list<string> the settings that were written
     */
    private function import(ConnectionInterface $financiero, bool $overwrite): array
    {
        // Fail the tenant outright when its Financiero database is unreachable.
        $financiero->getPdo();

        $values = $this->financieroValues($financiero);
        $settings = DocumentSetting::current();
        $imported = [];

        foreach ($values as $column => $value) {
            if (blank($value) || (! $overwrite && filled($settings->{$column}))) {
                continue;
            }

            $settings->{$column} = trim((string) $value);
            $imported[] = $column;
        }

        if ($imported !== []) {
            $settings->save();
        }

        return $imported;
    }

    /**
     * The settings as Financiero holds them. A table or column the tenant's
     * Financiero version lacks gives no value for its settings.
     *
     * @return array<string, mixed>
     */
    private function financieroValues(ConnectionInterface $financiero): array
    {
        $treasury = $this->firstRow(fn () => $financiero->table('tesoparametros')->where('estado', 'S')->first(['nombreteso']));
        $articles = $this->firstRow(fn () => $financiero->table('configbasica')->where('estado', 'S')->first(['art_predial', 'art_notificacion']));
        $signer = $this->firstRow(fn () => $financiero->table('firmaspdf_det')
            ->where('idfirmas', 8)->where('estado', 'S')->orderBy('orden')->first(['funcionario', 'titulo']));
        $barcode = $this->firstRow(fn () => $financiero->table('codigosbarras')
            ->where('estado', 'S')->where('tipo', '01')->first(['codini', 'codigo']));

        return [
            'treasurer_name' => $treasury->nombreteso ?? null,
            'legal_basis_text' => $articles->art_predial ?? null,
            'appeal_text' => DocumentSetting::appealTextFromArticles($articles->art_notificacion ?? null, $articles->art_predial ?? null),
            'clearance_signer_name' => $signer->funcionario ?? null,
            'clearance_signer_title' => $signer->titulo ?? null,
            'barcode_prefix' => $barcode->codini ?? null,
            'barcode_code' => $barcode->codigo ?? null,
        ];
    }

    /**
     * @param  callable(): ?object  $query
     */
    private function firstRow(callable $query): ?object
    {
        try {
            return $query();
        } catch (Throwable $e) {
            $this->warn('  '.$e->getMessage());

            return null;
        }
    }
}
