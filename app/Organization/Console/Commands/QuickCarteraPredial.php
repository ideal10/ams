<?php

namespace App\Organization\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Concerns\TenantAwareCommand;
use Stancl\Tenancy\Concerns\HasATenantsOption;
use App\Organization\Models\Tesoreria\CarteraPredial;
use App\Organization\Jobs\Tesoreria\GenerateCarteraPredial;

class QuickCarteraPredial extends Command
{
    use TenantAwareCommand, HasATenantsOption;

    protected $signature = 'ams:quick-cartera-predial {--R|rurales} {--U|urbanos} {--D|min_deuda=0} {--N|now=}';

    protected $description = 'Dispatch GenerateCarteraPredial job';

    public function handle()
    {
        if (! ($this->option('rurales') || $this->option('urbanos'))) {
            $this->error('Debe especificar al menos un tipo de predio');
            return;
        }

        $carteraPredial = CarteraPredial::create([
            'min_deuda' => $this->option('min_deuda'),
            'rurales' => $this->option('rurales'),
            'urbanos' => $this->option('urbanos'),
        ]);

        $now = null;

        if ($this->hasOption('now')) {
            $now = Carbon::create($this->option('now'));
            $carteraPredial->created_at = $now;
            $carteraPredial->save();
        }

        $this->table(['Id', 'Min Deuda', 'Rurales', 'Urbanos', 'Now'], [
            [$carteraPredial->id, $carteraPredial->min_deuda, $carteraPredial->rurales, $carteraPredial->urbanos, $now ?? 'N/A']
        ]);

        dispatch(new GenerateCarteraPredial($carteraPredial, now: $now));

        $this->info('GenerateCarteraPredial Job dispatched successfully');
    }
}
