<?php

namespace App\Organization\Console\Commands;

use App\Organization\Models\Tesoreria\Interes;
use Illuminate\Console\Command;

class AddInteres extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:add-interes {moratorio} {corriente=0} {mes=-1} {vigencia=-1}';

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
        $mes = $this->argument('mes') == -1 ? now()->month : $this->argument('mes');
        $vigencia = $this->argument('vigencia') == -1 ? now()->year : $this->argument('vigencia');

        Interes::upsert([[
            'mes' => $mes,
            'vigencia' => $vigencia,
            'moratorio' => $this->argument('moratorio'),
            'corriente' => $this->argument('corriente')
        ]], ['mes', 'vigencia'], ['moratorio', 'corriente']);
    }
}
