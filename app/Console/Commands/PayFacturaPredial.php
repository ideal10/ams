<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Tesoreria\FacturaPredial;
use App\Models\Tesoreria\Predio;

class PayFacturaPredial extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:pay-factura-predial {factura_predial_id*}';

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
        $processed = [];

        $this->withProgressBar(collect($this->argument('factura_predial_id')), function ($id) use (&$processed) {
            if (($facturaPredial = FacturaPredial::find($this->argument('factura_predial_id'))) === null) {
                $this->error("\nDebe especificar un id de factura predial válido: " . $id);
                return;
            }

            if ($facturaPredial->data['factura_pagada']) {
                $this->warn("\nLa factura predial ya se encuentra pagada: " . $facturaPredial->id);
                return;
            }

            if (! $facturaPredial->pay()) {
                $this->error("\nUn error ocurrió al intentar pagar la factura predial: " . $facturaPredial->id);
                return;
            }

            $predio = Predio::find($facturaPredial->data['id']);
            $vigencias = collect($facturaPredial->data['vigencias'])->where('selected', true)->orWhere('isSelected', true)->pluck('vigencia');

            $processed[] = [$facturaPredial->id, $facturaPredial->data['totales']['liquidacion'],
                $predio->codigo_catastro . ' | ' . $predio->main_propietario()?->documento ?? 'N/A' . ' - ' . $predio->main_propietario()?->nombre_propietario ?? 'N/A',
                implode(', ', $vigencias->toArray())
            ];
        });

        $this->newLine(2);

        $this->table(['ID', 'Valor', 'Predio', 'Vigencias'], $processed);

        $this->newLine();

        $this->info(count($processed) . ' Factura(s) predial(es) pagada(s) exitosamente');
    }
}
