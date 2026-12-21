<?php

namespace App\Http\Controllers;

use App\Enums\AdminCommandKind;
use App\Enums\AdminCommandRunStatus;
use App\Jobs\RunAdminCommand;
use App\Models\AdminCommandRun;
use App\Models\Tenant;
use App\Services\CommandRunner\AdminCommandRunner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Admin's command runner: artisan commands and PHP scripts run on the
 * server from the browser, each confirmed with the user's password and kept
 * with its output in `admin_command_runs`.
 */
class AdminCommandRunController extends Controller
{
    public function index(Request $request, AdminCommandRunner $runner): Response
    {
        $rerun = $request->integer('rerun') ? AdminCommandRun::find($request->integer('rerun')) : null;

        return Inertia::render('command-runs/Index', [
            'runs' => AdminCommandRun::query()
                ->with('adminUser:id,name,username')
                ->latest('id')
                ->paginate(20)
                ->through(fn (AdminCommandRun $run): array => $this->present($run, withOutput: false)),
            'commands' => collect($runner->artisanCommands())
                ->map(fn (string $description, string $name): array => ['name' => $name, 'description' => $description])
                ->values(),
            'tenants' => Tenant::orderBy('name')->get(['id', 'name']),
            'rerun' => $rerun?->only(['kind', 'command', 'arguments', 'code', 'tenant_id']),
        ]);
    }

    public function store(Request $request, AdminCommandRunner $runner): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'current_password:admin'],
            'kind' => ['required', Rule::enum(AdminCommandKind::class)],
            'command' => ['required_if:kind,artisan', 'nullable', 'string', 'max:255'],
            'arguments' => ['nullable', 'string', 'max:4000'],
            'code' => ['required_if:kind,php', 'nullable', 'string', 'max:65000'],
            'tenant_id' => ['nullable', 'string', Rule::exists(Tenant::class, 'id')],
        ]);

        $kind = AdminCommandKind::from($validated['kind']);

        if ($kind === AdminCommandKind::Artisan) {
            if (! $runner->isAvailable($validated['command'])) {
                throw ValidationException::withMessages(['command' => 'Unknown command, or one that cannot run here.']);
            }

            try {
                $runner->tokenize($validated['arguments'] ?? '');
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['arguments' => $e->getMessage()]);
            }
        }

        $run = AdminCommandRun::create([
            'admin_user_id' => $request->user('admin')->id,
            'kind' => $kind,
            'command' => $kind === AdminCommandKind::Artisan ? $validated['command'] : null,
            'arguments' => $kind === AdminCommandKind::Artisan ? ($validated['arguments'] ?? null) : null,
            'code' => $kind === AdminCommandKind::Php ? $validated['code'] : null,
            'tenant_id' => $kind === AdminCommandKind::Php ? ($validated['tenant_id'] ?? null) : null,
            'status' => AdminCommandRunStatus::Queued,
        ]);

        RunAdminCommand::dispatch($run);

        return to_route('admin.command-runs.show', $run);
    }

    public function show(AdminCommandRun $commandRun): Response
    {
        return Inertia::render('command-runs/Show', [
            'run' => $this->present($commandRun->load('adminUser:id,name,username', 'tenant:id,name'), withOutput: true),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AdminCommandRun $run, bool $withOutput): array
    {
        return [
            'id' => $run->id,
            'kind' => $run->kind->value,
            'command' => $run->command,
            'arguments' => $run->arguments,
            'code' => $run->code,
            'summary' => $run->summary(),
            'tenant' => $run->tenant?->only(['id', 'name']),
            'status' => $run->status->value,
            'finished' => $run->status->isFinished(),
            'exit_code' => $run->exit_code,
            'user' => $run->adminUser?->only(['name', 'username']),
            'output' => $withOutput ? $run->output : null,
            'created_at' => $run->created_at,
            'started_at' => $run->started_at,
            'finished_at' => $run->finished_at,
        ];
    }
}
