<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Tesoreria\FacturaPredial;

class PayFacturaPredial extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:pay-factura-predial {factura_predial_id}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        if (empty($this->argument('factura_predial_id')) ||
            ($facturaPredial = FacturaPredial::find($this->argument('factura_predial_id'))) === null) {
            $this->error('Debe especificar un id de factura predial válido');
            return;
        }

        $this->table(['ID', 'Valor', 'Pague hasta'], [
            [$facturaPredial->id, $facturaPredial->data['totales']['liquidacion'], $facturaPredial->data['pague_hasta']]
        ]);

        if ($facturaPredial->data['factura_pagada']) {
            $this->warn('La factura predial ya se encuentra pagada');
            return;
        }

        if (! $facturaPredial->pay()) {
            $this->error('Un error ocurrió al intentar pagar la factura predial');
        } else {
            $this->info('Factura predial pagada exitosamente');
        }
    }
}
