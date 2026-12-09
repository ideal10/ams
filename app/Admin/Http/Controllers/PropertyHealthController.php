<?php

namespace App\Admin\Http\Controllers;

use App\Admin\Models\PropertyRepairRun;
use App\Admin\Services\PropertyHealth\RevertRunner;
use App\Admin\Services\PropertyHealth\RowCodec;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dev-admin tool to inspect and correct a tenant's property data. Every tenant
 * query runs inside `$tenant->run()`, and central models (the admin user) are
 * resolved before entering it, since the tenant connection has no `admin_users`.
 */
class PropertyHealthController extends Controller
{
    public function index(Tenant $tenant): Response
    {
        $recentRuns = $tenant->run(fn () => PropertyRepairRun::query()->latest()->limit(5)->get());

        return Inertia::render('property-health/Index', [
            'tenant' => $this->tenantProps($tenant),
            'recentRuns' => $recentRuns,
        ]);
    }

    public function runs(Tenant $tenant): Response
    {
        $runs = $tenant->run(fn () => PropertyRepairRun::query()->latest()->paginate(20)->withQueryString());

        return Inertia::render('property-health/Runs', [
            'tenant' => $this->tenantProps($tenant),
            'runs' => $runs,
        ]);
    }

    public function showRun(Tenant $tenant, string $run, RevertRunner $reverter): Response
    {
        [$record, $snapshots, $conflicts] = $tenant->run(function () use ($run, $reverter) {
            $record = PropertyRepairRun::query()->findOrFail($run);
            $snapshots = $record->snapshots()->paginate(50, pageName: 'snapshots')->withQueryString();
            $snapshots->through(fn ($snapshot) => [
                'sequence' => $snapshot->sequence,
                'table_name' => $snapshot->table_name,
                'row_id' => $snapshot->row_id,
                'operation' => $snapshot->operation,
                'before' => RowCodec::forDisplay($snapshot->beforeRow()),
                'after' => RowCodec::forDisplay($snapshot->afterRow()),
            ]);

            $conflicts = $record->status === PropertyRepairRun::STATUS_APPLIED
                ? array_map(fn (array $conflict) => [
                    ...$conflict,
                    'expected' => RowCodec::forDisplay($conflict['expected']),
                    'actual' => RowCodec::forDisplay($conflict['actual']),
                ], $reverter->conflicts($record))
                : [];

            return [$record, $snapshots, $conflicts];
        });

        return Inertia::render('property-health/RunShow', [
            'tenant' => $this->tenantProps($tenant),
            'run' => $record,
            'snapshots' => $snapshots,
            'conflicts' => $conflicts,
        ]);
    }

    public function revert(Request $request, Tenant $tenant, string $run, RevertRunner $reverter): RedirectResponse
    {
        Gate::authorize('repair-tenant-data');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'overrides' => ['array'],
            'overrides.*' => ['string', 'max:255'],
        ]);
        $admin = $request->user('admin');

        $tenant->run(function () use ($run, $reverter, $admin, $validated) {
            $reverter->revert(PropertyRepairRun::query()->findOrFail($run), $admin, $validated['reason'], $validated['overrides'] ?? []);
        });

        return to_route('admin.property-health.runs.show', [$tenant, $run])->with('admin.success', 'The run was reverted.');
    }

    /**
     * @return array{id: string, name: string|null}
     */
    private function tenantProps(Tenant $tenant): array
    {
        return ['id' => $tenant->id, 'name' => $tenant->name];
    }
}
