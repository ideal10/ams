<?php

namespace App\Organization\Console\Commands;

use App\Organization\Helpers\Tesoreria\PredialTransactionContabilidad;
use Illuminate\Console\Command;
use App\Organization\Models\Tesoreria\PredialTransaction;
use App\Organization\Models\Tesoreria\Predio;
use Stancl\Tenancy\Concerns\TenantAwareCommand;
use Stancl\Tenancy\Concerns\HasATenantsOption;

class PayPredialTransaction extends Command
{
    use TenantAwareCommand, HasATenantsOption;

    protected $signature = 'ams:pay-predial-transaction {--S|update-state} {--U|uuid} {predial_transaction_id*}';

    protected $description = '';

    public function handle()
    {
        $processed = [];

        $this->withProgressBar(collect($this->argument('predial_transaction_id')), function ($id) use (&$processed) {
            if ($this->option('uuid')) {
                if (($predialTransaction = PredialTransaction::where('uuid', $id)->first()) === null) {
                    $this->error("\nDebe especificar un uuid de transaccion valido: " . $id);
                    return;
                }
            } else {
                if (($predialTransaction = PredialTransaction::find($id)) === null) {
                    $this->error("\nDebe especificar un id de transaccion valido: " . $id);
                    return;
                }
            }

            if ($predialTransaction->status === 'success') {
                $this->warn("\nLa transaccion ya fue exitosa: " . $predialTransaction->id);
                return;
            }

            $facturaPredial = $predialTransaction->facturaPredial;

            if (! $facturaPredial->data['factura_pagada']) {
                if (! $facturaPredial->pay()) {
                    $this->error("\nUn error ocurrió al intentar pagar la factura predial: " . $facturaPredial->id);
                    return;
                }
            } else {
                $this->warn("\nLa factura predial ya se encuentra pagada: " . $facturaPredial->id);
            }

            $predialContabilidad = new PredialTransactionContabilidad;

            try {
                $predialContabilidad->transferenciaAprovada($predialTransaction);
            } catch (\Throwable $e) {
                $this->error("\nError al intentar realizar contabilidad de la transaccion: " . $e->getMessage());
                return;
            }

            $predio = Predio::find($facturaPredial->data['id']);
            $vigencias = collect($facturaPredial->data['liquidacion']['vigencias'])
                ->filter(fn($v) => $v['selected'] ?? $v['isSelected'] ?? false)
                ->pluck('vigencia');

            $processed[] = [
                $predialTransaction->id,
                $predialTransaction->uuid,
                $predialTransaction->payment_provider,
                $facturaPredial->id,
                $facturaPredial->data['totales']['liquidacion'],
                $predio->codigo_catastro . ' | ' . $predio->main_propietario()?->documento ?? 'N/A' . ' - ' . $predio->main_propietario()?->nombre_propietario ?? 'N/A',
                implode(', ', $vigencias->toArray())
            ];
        });

        $this->newLine(2);

        $this->table(['ID', 'UUID', 'Pasarela', 'Factura ID', 'Factura Valor', 'Factura Predio', 'Factura Vigencias'], $processed);

        $this->newLine();

        $this->info(count($processed) . ' Transaccion(es) pagada(s) exitosamente');
    }
}
