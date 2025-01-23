<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Tesoreria\CarteraPredial;
use App\Jobs\Tesoreria\GenerateCarteraPredial;

class QuickCarteraPredial extends Command
{
    protected $signature = 'app:quick-cartera-predial {min_deuda=0} {--rurales} {--urbanos}';

    protected $description = 'Command description';

    public function handle()
    {
        if (! ($this->option('rurales') || $this->option('urbanos'))) {
            $this->error('Debe especificar al menos un tipo de predio');
            return;
        }

        $carteraPredial = CarteraPredial::create([
            'min_deuda' => $this->argument('min_deuda'),
            'rurales' => $this->option('rurales'),
            'urbanos' => $this->option('urbanos'),
        ]);

        GenerateCarteraPredial::dispatch($carteraPredial);
    }
}
