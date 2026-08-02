<?php

namespace Database\Seeders\Private\Treasury;

use App\Private\Models\Treasury\InterestRate;
use Illuminate\Database\Seeder;

class InterestRateSeeder extends Seeder
{
    /**
     * Seed the database.
     */
    public function run(): void
    {
        $current = now()->startOfMonth();

        // Six months of historical rates ending on the current month, drifting
        // slightly month to month like real usury-rate publications do.
        collect(range(5, 0))->each(function (int $monthsAgo) use ($current): void {
            $date = $current->copy()->subMonths($monthsAgo);
            $drift = (5 - $monthsAgo) * 0.15;

            InterestRate::factory()->create([
                'applies_in_year' => $date->year,
                'applies_in_month' => $date->month,
                'current_rate' => round(18.5 + $drift, 2),
                'late_rate' => round(27.75 + $drift, 2),
                'is_active' => true,
            ]);
        });
    }
}
