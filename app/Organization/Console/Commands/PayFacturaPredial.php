<?php

namespace App\Organization\Console\Commands;

use Illuminate\Console\Command;
use App\Organization\Models\Tesoreria\FacturaPredial;
use App\Organization\Models\Tesoreria\Predio;
use Stancl\Tenancy\Concerns\TenantAwareCommand;
use Stancl\Tenancy\Concerns\HasATenantsOption;

class PayFacturaPredial extends Command
{
    use TenantAwareCommand, HasATenantsOption;

    protected $signature = 'ams:pay-factura-predial {factura_predial_id*}';

    protected $description = '';

    public function handle()
    {
        $processed = [];

        $this->withProgressBar(collect($this->argument('factura_predial_id')), function ($id) use (&$processed) {
            if (($facturaPredial = FacturaPredial::find($id)) === null) {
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
            $vigencias = collect($facturaPredial->data['liquidacion']['vigencias'])
                ->filter(fn ($v) => $v['selected'] ?? $v['isSelected'] ?? false)
                ->pluck('vigencia');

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
