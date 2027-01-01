<?php

namespace App\Console\Commands;

use App\Console\Concerns\WalksTenants;
use App\Models\Tenant;
use App\Office\Services\Financiero\FinancieroDoctor;
use Illuminate\Console\Command;

/**
 * Says, one line each, whether everything an entity's bridge with Financiero
 * needs is in place, and what to do about what is not. Changes nothing.
 */
class DiagnoseFinancieroBridge extends Command
{
    use WalksTenants;

    protected $signature = 'financiero:doctor
        {--tenant= : Only examine the given tenant ID (defaults to all active tenants)}';

    protected $description = 'Check everything the bridge with Financiero needs to work';

    public function handle(FinancieroDoctor $doctor): int
    {
        $hasProblems = false;

        $exitCode = $this->walkTenants(function (Tenant $tenant) use ($doctor, &$hasProblems): void {
            $this->line("<options=bold>{$tenant->id} {$tenant->name}</>");

            foreach ($doctor->examine($tenant) as ['name' => $name, 'status' => $status, 'finding' => $finding, 'advice' => $advice]) {
                $hasProblems = $hasProblems || $status === FinancieroDoctor::PROBLEM;
                $mark = match ($status) {
                    FinancieroDoctor::OK => '<info>bien</info>   ',
                    FinancieroDoctor::WARNING => '<comment>aviso</comment>  ',
                    FinancieroDoctor::PROBLEM => '<error>falla</error>  ',
                };
                $this->line("  {$mark}{$name}: {$finding}".($advice === null ? '' : " {$advice}"));
            }
        });

        return $hasProblems ? self::FAILURE : $exitCode;
    }
}
