<?php

namespace App\Console\Commands;

use App\Models\Tesoreria\Descuento;
use App\Models\Tesoreria\Interes;
use Illuminate\Console\Command;

class AddInteres extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:truncate-descuentos {es_nacional=false}';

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
        Descuento::where('es_nacional', $this->argument('es_nacional'))->forceDelete();
    }
}
