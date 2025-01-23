<?php

namespace App\Console\Commands;

use App\Models\Tesoreria\Descuento;
use Illuminate\Console\Command;

class TruncateDescuentos extends Command
{
    protected $signature = 'ams:truncate-descuentos {es_nacional=false}';

    protected $description = 'Truncate Descuentos';

    public function handle()
    {
        Descuento::where('es_nacional', $this->argument('es_nacional'))->forceDelete();
    }
}
