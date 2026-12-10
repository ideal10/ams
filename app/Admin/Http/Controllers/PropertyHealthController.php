<?php

namespace App\Admin\Http\Controllers;

use App\Admin\Models\PropertyRepairRun;
use App\Admin\Services\PropertyHealth\CheckRegistry;
use App\Admin\Services\PropertyHealth\DismissalStore;
use App\Admin\Services\PropertyHealth\PropertyCheck;
use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RepairCatalog;
use App\Admin\Services\PropertyHealth\RepairPreview;
use App\Admin\Services\PropertyHealth\RepairRunner;
use App\Admin\Services\PropertyHealth\RevertRunner;
use App\Admin\Services\PropertyHealth\RowCodec;
use App\Admin\Services\PropertyHealth\TextScanCheck;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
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
        [$count, $dismissed] = $tenant->run(fn () => [$found->count(), $found->count(dismissed: true)]);

        return response()->json([
            'count' => $count,
            'dismissed' => $dismissed,
            'capped' => $found instanceof TextScanCheck && $count >= TextScanCheck::CAP,
        ]);
    }

    public function showCheck(Request $request, Tenant $tenant, CheckRegistry $registry, RepairCatalog $catalog, DismissalStore $dismissals, string $check): Response
    {
        $found = $this->findCheck($registry, $check);
        $page = max(1, (int) $request->query('page', 1));
        $showDismissed = $request->boolean('dismissed');

        [$findings, $dismissedCount] = $tenant->run(function () use ($found, $page, $showDismissed, $dismissals) {
            $findings = $found->findings($page, 25, $showDismissed)->withQueryString();

            return [
                $showDismissed ? $dismissals->annotate($found->key(), $findings) : $findings,
                $found->count(dismissed: true),
            ];
        });

        return Inertia::render('property-health/Check', [
            'tenant' => $this->tenantProps($tenant),
            'check' => $this->checkProps($found) + [
                'explanation' => $found->explanation(),
                'columns' => $found->columns(),
                'capped' => $found instanceof TextScanCheck && $findings->total() >= TextScanCheck::CAP,
                'repairs' => collect($catalog->forCheck($found->key()))->keys()->values(),
            ],
            'findings' => $findings,
            'showDismissed' => $showDismissed,
            'dismissedCount' => $dismissedCount,
        ]);
    }

    /**
     * What can be done about one finding, with the fields each option needs.
     */
    public function proposals(Request $request, Tenant $tenant, CheckRegistry $registry, RepairCatalog $catalog, string $check): JsonResponse
    {
        $found = $this->findCheck($registry, $check);
        $subjectId = (string) $request->validate(['subject_id' => ['required', 'string', 'max:255']])['subject_id'];

        $proposals = $tenant->run(function () use ($found, $catalog, $subjectId) {
            $finding = $found->find($subjectId) ?? $this->gone();

            return collect($catalog->forCheck($found->key()))
                ->map(fn (ProposesRepair $repair, string $key) => ['key' => $key] + $repair->proposal($finding['subject_type'], $subjectId))
                ->values()
                ->all();
        });

        return response()->json(['proposals' => $proposals]);
    }

    /**
     * Runs a repair in a transaction that is rolled back and reports what it would change.
     */
    public function preview(Request $request, Tenant $tenant, CheckRegistry $registry, RepairCatalog $catalog, RepairRunner $runner, string $check): JsonResponse
    {
        [$repair, $params] = $this->repairInput($request, $registry, $catalog, $check);

        $preview = $tenant->run(function () use ($registry, $check, $params, $runner, $repair) {
            $finding = $registry->find($check)->find($params['subject_id']) ?? $this->gone();

            return $runner->preview($repair, array_merge($params, ['subject_type' => $finding['subject_type']]));
        });

        return response()->json($this->previewPayload($preview));
    }

    public function apply(Request $request, Tenant $tenant, CheckRegistry $registry, RepairCatalog $catalog, RepairRunner $runner, string $check): JsonResponse
    {
        Gate::authorize('repair-tenant-data');

        [$repair, $params] = $this->repairInput($request, $registry, $catalog, $check);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'confirmation' => ['required', 'string', 'max:20'],
        ]);
        $admin = $request->user('admin');

        $run = $tenant->run(function () use ($registry, $check, $params, $runner, $repair, $admin, $validated) {
            $finding = $registry->find($check)->find($params['subject_id']) ?? $this->gone();

            return $runner->apply($repair, array_merge($params, ['subject_type' => $finding['subject_type']]), $admin, $validated['reason'], $validated['confirmation']);
        });

        return response()->json(['run_id' => $run->id]);
    }

    public function dismiss(Request $request, Tenant $tenant, CheckRegistry $registry, DismissalStore $dismissals, string $check): JsonResponse
    {
        Gate::authorize('repair-tenant-data');

        $found = $this->findCheck($registry, $check);
        $validated = $request->validate([
            'subject_id' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $admin = $request->user('admin');

        $tenant->run(function () use ($found, $dismissals, $validated, $admin) {
            $finding = $found->find($validated['subject_id']) ?? $this->gone();

            $dismissals->dismiss($found->key(), $finding['subject_type'], $finding['subject_id'], $validated['reason'], $admin, $finding['evidence']);
        });

        return response()->json(['dismissed' => true]);
    }

    public function restoreDismissed(Request $request, Tenant $tenant, CheckRegistry $registry, DismissalStore $dismissals, string $check): JsonResponse
    {
        Gate::authorize('repair-tenant-data');

        $found = $this->findCheck($registry, $check);
        $subjectId = $request->validate(['subject_id' => ['required', 'string', 'max:255']])['subject_id'];

        $tenant->run(fn () => $dismissals->restore($found->key(), $subjectId));

        return response()->json(['dismissed' => false]);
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
     * Validates the repair a reviewer picked for a finding of this check.
     *
     * @return array{0: ProposesRepair, 1: array<string, mixed>}
     */
    private function repairInput(Request $request, CheckRegistry $registry, RepairCatalog $catalog, string $check): array
    {
        $this->findCheck($registry, $check);
        $offered = $catalog->forCheck($check);

        $validated = $request->validate([
            'repair' => ['required', 'string', 'in:'.implode(',', array_keys($offered))],
            'subject_id' => ['required', 'string', 'max:255'],
            'params' => ['array'],
            'params.*' => ['nullable', 'string', 'max:2000'],
        ]);

        return [$offered[$validated['repair']], array_merge($validated['params'] ?? [], ['subject_id' => $validated['subject_id']])];
    }

    /**
     * @return array{token: string, summary: array<string, mixed>, counts: array<string, array<string, int>>, changes: list<array<string, mixed>>, truncated: bool}
     */
    private function previewPayload(RepairPreview $preview): array
    {
        $changes = array_map(function (array $change) {
            $before = RowCodec::forDisplay($change['before']);
            $after = RowCodec::forDisplay($change['after']);

            if ($change['operation'] === 'updated') {
                $changed = array_keys(array_filter($after, fn (mixed $value, string $column) => ($before[$column] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
                $before = array_intersect_key($before, array_flip($changed));
                $after = array_intersect_key($after, array_flip($changed));
            }

            return ['table' => $change['table'], 'id' => $change['id'], 'operation' => $change['operation'], 'before' => $before, 'after' => $after];
        }, array_slice($preview->changes, 0, 50));

        return [
            'token' => $preview->token(),
            'summary' => $preview->summary,
            'counts' => $preview->countsByTable(),
            'changes' => $changes,
            'truncated' => count($preview->changes) > 50,
        ];
    }

    private function gone(): never
    {
        throw ValidationException::withMessages(['subject_id' => 'This finding no longer exists: the data has changed. Reload the page.']);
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
