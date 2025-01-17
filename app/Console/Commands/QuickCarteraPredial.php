<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use App\Jobs\Tesoreria\GenerateCarteraPredial;
use App\Models\Tesoreria\FacturaMasiva;

class QuickCarteraPredial extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:quick-cartera-predial {min_deuda=0} {vigencias=-1} {--rurales} {--urbanos}';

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
        if (! ($this->option('rurales') || $this->option('urbanos'))) {
            $this->error('Debe especificar al menos un tipo de predio');
            return;
        }

        $facturaMasiva = FacturaMasiva::create([
            'min_deuda' => $this->argument('min_deuda'),
            'vigencias' => $this->argument('vigencias'),
            'rurales' => $this->option('rurales'),
            'urbanos' => $this->option('urbanos'),
        ]);

        //GenerateCarteraPredial::dispatch($facturaMasiva);
        Bus::dispatch(new GenerateCarteraPredial($facturaMasiva));
    }
}
