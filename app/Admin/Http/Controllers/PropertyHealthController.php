<?php

namespace App\Admin\Http\Controllers;

use App\Admin\Models\PropertyRepairRun;
use App\Admin\Services\PropertyHealth\CheckRegistry;
use App\Admin\Services\PropertyHealth\PropertyCheck;
use App\Admin\Services\PropertyHealth\RevertRunner;
use App\Admin\Services\PropertyHealth\RowCodec;
use App\Admin\Services\PropertyHealth\TextScanCheck;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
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
    public function index(Tenant $tenant, CheckRegistry $registry): Response
    {
        $recentRuns = $tenant->run(fn () => PropertyRepairRun::query()->latest()->limit(5)->get());

        $categories = [];

        foreach (CheckRegistry::CATEGORIES as $key => $title) {
            $categories[] = [
                'key' => $key,
                'title' => $title,
                'checks' => collect($registry->all())
                    ->filter(fn (PropertyCheck $check) => $check->category() === $key)
                    ->map(fn (PropertyCheck $check) => $this->checkProps($check))
                    ->values(),
            ];
        }

        return Inertia::render('property-health/Index', [
            'tenant' => $this->tenantProps($tenant),
            'recentRuns' => $recentRuns,
            'categories' => $categories,
        ]);
    }

    /**
     * Number of findings of one check, loaded on demand because scans read large tables.
     */
    public function count(Tenant $tenant, CheckRegistry $registry, string $check): JsonResponse
    {
        $found = $this->findCheck($registry, $check);
        $count = $tenant->run(fn () => $found->count());

        return response()->json([
            'count' => $count,
            'capped' => $found instanceof TextScanCheck && $count >= TextScanCheck::CAP,
        ]);
    }

    public function showCheck(Tenant $tenant, CheckRegistry $registry, string $check): Response
    {
        $found = $this->findCheck($registry, $check);
        $page = max(1, (int) request()->query('page', 1));

        $findings = $tenant->run(fn () => $found->findings($page, 25)->withQueryString());

        return Inertia::render('property-health/Check', [
            'tenant' => $this->tenantProps($tenant),
            'check' => $this->checkProps($found) + [
                'explanation' => $found->explanation(),
                'columns' => $found->columns(),
                'capped' => $found instanceof TextScanCheck && $findings->total() >= TextScanCheck::CAP,
            ],
            'findings' => $findings,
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

    private function findCheck(CheckRegistry $registry, string $key): PropertyCheck
    {
        return $registry->find($key) ?? abort(404);
    }

    /**
     * @return array{key: string, title: string, category: string, severity: string, summary: string}
     */
    private function checkProps(PropertyCheck $check): array
    {
        return [
            'key' => $check->key(),
            'title' => $check->title(),
            'category' => $check->category(),
            'severity' => $check->severity()->value,
            'summary' => $check->explanation()['what'],
        ];
    }

    /**
     * @return array{id: string, name: string|null}
     */
    private function tenantProps(Tenant $tenant): array
    {
        return ['id' => $tenant->id, 'name' => $tenant->name];
    }
}
