<?php

namespace Tests\Admin\Feature;

use App\Enums\AdminCommandRunStatus;
use App\Models\AdminCommandRun;
use App\Models\AdminUser;
use App\Models\Tenant;
use App\Services\CommandRunner\AdminCommandRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class AdminCommandRunTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['admin.command_runner.enabled' => true, 'admin.command_runner.users' => []]);
        $this->admin = AdminUser::factory()->create(['username' => 'operator']);
        $this->actingAs($this->admin, 'admin');
    }

    public function test_the_runner_does_not_exist_unless_enabled(): void
    {
        config(['admin.command_runner.enabled' => false]);

        $this->get(route('admin.command-runs.index'))->assertNotFound();
        $this->post(route('admin.command-runs.store'), ['kind' => 'artisan', 'command' => 'about', 'password' => 'password'])->assertNotFound();
        $this->get(route('admin.entities.index'))->assertInertia(fn ($page) => $page->where('commandRunnerAvailable', false));
    }

    public function test_the_runner_is_limited_to_the_listed_users(): void
    {
        config(['admin.command_runner.users' => ['someone-else']]);

        $this->get(route('admin.command-runs.index'))->assertNotFound();

        config(['admin.command_runner.users' => ['someone-else', 'operator']]);

        $this->get(route('admin.command-runs.index'))->assertOk();
    }

    public function test_guests_are_sent_to_the_login(): void
    {
        auth('admin')->logout();

        $this->get(route('admin.command-runs.index'))->assertRedirect();
    }

    public function test_the_index_lists_the_commands_and_the_history(): void
    {
        AdminCommandRun::create(['admin_user_id' => $this->admin->id, 'kind' => 'artisan', 'command' => 'about', 'status' => 'succeeded', 'exit_code' => 0]);

        $this->get(route('admin.command-runs.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('command-runs/Index', false)
                ->where('commandRunnerAvailable', true)
                ->has('runs.data', 1)
                ->where('runs.data.0.summary', 'artisan about')
                ->where('commands', fn ($commands) => collect($commands)->contains('name', 'tenants:feature')
                    && ! collect($commands)->contains('name', 'tinker')
                    && ! collect($commands)->contains('name', 'queue:work')));
    }

    public function test_a_run_needs_the_users_password(): void
    {
        Process::fake();

        $this->post(route('admin.command-runs.store'), ['kind' => 'artisan', 'command' => 'about', 'password' => 'wrong'])
            ->assertSessionHasErrors('password');

        $this->assertSame(0, AdminCommandRun::count());
        Process::assertNothingRan();
    }

    public function test_an_artisan_command_runs_with_its_arguments_and_keeps_its_output(): void
    {
        Process::fake(['*' => Process::result(output: "done\n", exitCode: 0)]);

        $response = $this->post(route('admin.command-runs.store'), [
            'kind' => 'artisan',
            'command' => 'tenants:feature',
            'arguments' => 'tenant-settings --tenant="01 AB" --on',
            'password' => 'password',
        ]);

        $run = AdminCommandRun::sole();
        $response->assertRedirect(route('admin.command-runs.show', $run));

        Process::assertRan(fn (PendingProcess $process): bool => array_slice($process->command, 1) === [
            base_path('artisan'), 'tenants:feature', 'tenant-settings', '--tenant=01 AB', '--on', '--no-interaction',
        ] && $process->path === base_path());

        $this->assertSame(AdminCommandRunStatus::Succeeded, $run->status);
        $this->assertSame(0, $run->exit_code);
        $this->assertSame("done\n", $run->output);
        $this->assertSame($this->admin->id, $run->admin_user_id);
        $this->assertNotNull($run->finished_at);
    }

    public function test_a_failing_command_is_recorded_as_failed(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'boom', exitCode: 1)]);

        $this->post(route('admin.command-runs.store'), ['kind' => 'artisan', 'command' => 'about', 'password' => 'password']);

        $run = AdminCommandRun::sole();
        $this->assertSame(AdminCommandRunStatus::Failed, $run->status);
        $this->assertSame(1, $run->exit_code);
        $this->assertSame("boom\n", $run->output);
    }

    public function test_unknown_or_unavailable_commands_are_rejected(): void
    {
        Process::fake();

        foreach (['does-not-exist', 'tinker', 'queue:work'] as $command) {
            $this->post(route('admin.command-runs.store'), ['kind' => 'artisan', 'command' => $command, 'password' => 'password'])
                ->assertSessionHasErrors('command');
        }

        $this->post(route('admin.command-runs.store'), ['kind' => 'artisan', 'command' => 'about', 'arguments' => '"unclosed', 'password' => 'password'])
            ->assertSessionHasErrors('arguments');

        Process::assertNothingRan();
    }

    public function test_a_php_script_runs_on_standard_input_inside_the_chosen_tenant(): void
    {
        Process::fake(['*' => Process::result(output: '3')]);
        $tenantId = (string) Str::ulid();
        Tenant::withoutEvents(fn () => Tenant::create(['id' => $tenantId, 'name' => 'Script Tenant']));

        $this->post(route('admin.command-runs.store'), [
            'kind' => 'php',
            'code' => "<?php\necho App\\Models\\Tenant::count();",
            'tenant_id' => $tenantId,
            'password' => 'password',
        ])->assertSessionHasNoErrors();

        Process::assertRan(function (PendingProcess $process) use ($tenantId): bool {
            return count($process->command) === 1
                && str_contains($process->input, "require '".base_path('vendor/autoload.php')."';")
                && str_contains($process->input, "tenancy()->initialize(\\App\\Models\\Tenant::findOrFail('{$tenantId}'));")
                && str_contains($process->input, 'echo App\\Models\\Tenant::count();')
                && substr_count($process->input, '<?php') === 1;
        });

        $run = AdminCommandRun::sole();
        $this->assertSame("3\n", $run->output);
        $this->assertSame($tenantId, $run->tenant_id);
    }

    public function test_a_php_script_without_a_tenant_runs_centrally(): void
    {
        Process::fake();

        $this->post(route('admin.command-runs.store'), ['kind' => 'php', 'code' => 'echo 1;', 'password' => 'password'])
            ->assertSessionHasNoErrors();

        Process::assertRan(fn (PendingProcess $process): bool => ! str_contains($process->input, 'tenancy()->initialize'));
    }

    public function test_the_output_is_cut_at_the_limit(): void
    {
        config(['admin.command_runner.max_output_bytes' => 10]);
        Process::fake(['*' => Process::result(output: str_repeat('x', 50))]);

        $this->post(route('admin.command-runs.store'), ['kind' => 'artisan', 'command' => 'about', 'password' => 'password']);

        $this->assertStringStartsWith(str_repeat('x', 10)."\n[runner] Output cut", AdminCommandRun::sole()->output);
    }

    public function test_the_show_page_carries_the_output(): void
    {
        $run = AdminCommandRun::create(['admin_user_id' => $this->admin->id, 'kind' => 'php', 'code' => 'echo 1;', 'status' => 'running', 'output' => 'partial']);

        $this->get(route('admin.command-runs.show', $run))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('command-runs/Show', false)
                ->where('run.output', 'partial')
                ->where('run.finished', false));
    }

    public function test_the_arguments_are_split_like_a_shell_without_running_one(): void
    {
        $runner = app(AdminCommandRunner::class);

        $this->assertSame(['a', 'b c', 'd"e', '--x=1 2', '$(rm)', ';', '|'], $runner->tokenize(' a  "b c" "d\\"e" --x=\'1 2\' $(rm) ; | '));
        $this->assertSame([], $runner->tokenize('   '));
        $this->assertSame([''], $runner->tokenize('""'));

        $this->expectException(InvalidArgumentException::class);
        $runner->tokenize("'open");
    }

    public function test_real_processes_run_an_artisan_command_and_a_php_script(): void
    {
        $this->post(route('admin.command-runs.store'), ['kind' => 'artisan', 'command' => 'list', 'arguments' => '--raw tenants', 'password' => 'password']);
        $artisan = AdminCommandRun::latest('id')->first();

        $this->assertSame(AdminCommandRunStatus::Succeeded, $artisan->status, (string) $artisan->output);
        $this->assertStringContainsString('tenants:feature', $artisan->output);

        $this->post(route('admin.command-runs.store'), ['kind' => 'php', 'code' => "<?php
echo config('app.name') !== null ? 'booted' : 'not booted';", 'password' => 'password']);
        $php = AdminCommandRun::latest('id')->first();

        $this->assertSame(AdminCommandRunStatus::Succeeded, $php->status, (string) $php->output);
        $this->assertSame('booted', $php->output);
    }
}
