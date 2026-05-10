<?php

namespace App\Private\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use App\Private\Jobs\Treasury\ImportPrescripciones as PrescripcionesJob;

class ImportPrescripciones extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:import-prescripciones';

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
        PrescripcionesJob::dispatch();
    }
}
